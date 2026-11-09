<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Insights;
use Database\Seeders\PerfSeeder;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Local load check: fills a separate perf database with thousands of
 * students and applications, then times the main pages and lists the
 * slowest queries. It never touches the main database, never sends mail
 * and never queues a job. It only reports; it fixes nothing.
 */
class PerfSeed extends Command
{
    public const DATABASE = 'student_support_portal_perf';

    protected $signature = 'perf:seed
        {--students=5000 : Students to create}
        {--applications=25000 : Applications to create}
        {--timing-only : Skip seeding and time the pages on the existing perf database}';

    protected $description = 'Seed the separate perf database and time the main pages (local only)';

    /** @var list<array{page: string, sql: string, ms: float}>|null */
    private ?array $recorded = null;

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->components->error('perf:seed refuses to run in production.');

            return self::FAILURE;
        }

        $connection = (string) config('database.default');
        /** @var array<string, mixed> $base */
        $base = config("database.connections.{$connection}");

        if (($base['driver'] ?? null) !== 'mysql') {
            $this->components->error("perf:seed needs the MySQL connection; '{$connection}' uses ".($base['driver'] ?? 'unknown').'.');

            return self::FAILURE;
        }

        if (($base['database'] ?? null) === self::DATABASE) {
            $this->components->error('DB_DATABASE already points at the perf database; keep the normal database in .env.');

            return self::FAILURE;
        }

        if (! $this->createPerfDatabase($base)) {
            return self::FAILURE;
        }

        $this->switchToPerfDatabase($connection);

        if (! $this->option('timing-only')) {
            $this->components->info('Rebuilding '.self::DATABASE.' (migrate:fresh)...');
            $this->call('migrate:fresh', ['--force' => true]);
            $this->call('db:seed', ['--force' => true]);

            $seeder = new PerfSeeder((int) $this->option('students'), (int) $this->option('applications'));
            $seeder->setContainer($this->laravel)->setCommand($this)->__invoke();
            $this->printCounts();
        }

        $this->timePages();

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $base
     */
    private function createPerfDatabase(array $base): bool
    {
        config(['database.connections.perf_admin' => [...$base, 'database' => null]]);

        try {
            DB::connection('perf_admin')->statement(
                'CREATE DATABASE IF NOT EXISTS `'.self::DATABASE.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
            );
        } catch (Throwable $exception) {
            $this->components->error('Stopped: user "'.($base['username'] ?? '?').'" cannot create the database '.self::DATABASE.'.');
            $this->line($exception->getMessage());
            $this->line('Nothing was seeded and the main database was not touched. Create it as a MySQL admin and grant access, then run again:');
            $this->line('  CREATE DATABASE '.self::DATABASE.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;');
            $this->line('  GRANT ALL ON '.self::DATABASE.".* TO '".($base['username'] ?? '?')."'@'%';");

            return false;
        } finally {
            DB::purge('perf_admin');
        }

        return true;
    }

    /**
     * Point the app at the perf database and make sure nothing can send
     * mail, queue a job or log activity while the command runs.
     */
    private function switchToPerfDatabase(string $connection): void
    {
        config([
            "database.connections.{$connection}.database" => self::DATABASE,
            'queue.default' => 'perf-null',
            'queue.connections.perf-null' => ['driver' => 'null'],
            'mail.default' => 'array',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'activitylog.enabled' => false,
        ]);
        DB::purge($connection);

        $actual = DB::selectOne('select database() as name')->name ?? null;

        if ($actual !== self::DATABASE) {
            throw new \RuntimeException('Expected the connection to use '.self::DATABASE.", found {$actual}. Aborting.");
        }

        $this->components->info('Using database '.self::DATABASE.'.');
    }

    private function printCounts(): void
    {
        $tables = ['users', 'students', 'applications', 'application_events', 'application_messages', 'correspondence_messages', 'notifications', 'jobs'];

        $this->table(['Table', 'Rows'], array_map(fn (string $table) => [$table, number_format(DB::table($table)->count())], $tables));
    }

    private function timePages(): void
    {
        Model::preventLazyLoading(false);
        DB::listen(function (QueryExecuted $query) {
            if ($this->recorded !== null) {
                $this->recorded[] = ['page' => '', 'sql' => $this->interpolate($query), 'ms' => $query->time];
            }
        });

        $admin = User::query()->role('admin_officer')->orderBy('id')->firstOrFail();
        $hod = User::query()->role('hod')->orderBy('id')->firstOrFail();
        $dean = User::query()->role('dean')->orderBy('id')->firstOrFail();

        $typical = DB::table('applications')->select('student_id')->groupBy('student_id')->havingRaw('count(*) = 5')->value('student_id');
        $heaviest = DB::table('applications')->select('student_id')->groupBy('student_id')->orderByRaw('count(*) desc')->value('student_id');
        $heavyApplication = DB::table('application_events')->select('application_id')->groupBy('application_id')->orderByRaw('count(*) desc')->value('application_id');
        $programId = DB::table('programs')->where('code', 'BSAI')->value('id');

        $cases = [
            ['Student dashboard (5 applications)', $this->studentUser($typical), route('student.dashboard', absolute: false)],
            ['Student dashboard (most applications)', $this->studentUser($heaviest), route('student.dashboard', absolute: false)],
            ['Admin applications list', $admin, route('admin.applications.index', absolute: false)],
            ['Admin list, search by name', $admin, route('admin.applications.index', ['search' => 'Ahmed'], false)],
            ['Admin list, search by reg no', $admin, route('admin.applications.index', ['search' => 'SU92-BSSEM-F23'], false)],
            ['Admin list, status+priority+semester', $admin, route('admin.applications.index', ['status' => 'in_progress', 'priority' => 'high', 'semester' => 5], false)],
            ['Admin list, batch+program+sort priority', $admin, route('admin.applications.index', ['batch' => 'F23', 'program_id' => $programId, 'sort' => 'priority', 'direction' => 'desc'], false)],
            ['Admin list, roll no prefix', $admin, route('admin.applications.index', ['roll_no' => 'SU92-BSSEM-F23'], false)],
            ['Admin list, date range+category', $admin, route('admin.applications.index', ['date_from' => '2026-01-01', 'date_to' => '2026-12-31', 'category_id' => DB::table('application_categories')->orderBy('id')->value('id')], false)],
            ['Admin students list', $admin, route('admin.students.index', absolute: false)],
            ['Admin students, search by name', $admin, route('admin.students.index', ['search' => 'Ahmed'], false)],
            ['Admin students, search by reg no', $admin, route('admin.students.index', ['search' => 'SU92-BSSEM-F23'], false)],
            ['Admin students, batch+program+status', $admin, route('admin.students.index', ['batch' => 'F23', 'program_id' => $programId, 'status' => 'active'], false)],
            ['Application detail (most events)', $admin, route('admin.applications.show', [DB::table('applications')->where('id', $heavyApplication)->value('ulid')], false)],
            ['Application detail (mid application)', $admin, route('admin.applications.show', [DB::table('applications')->orderBy('id')->skip(12000)->value('ulid')], false)],
            ['HOD forwarded-to-me list', $hod, route('hod.applications.index', absolute: false)],
            ['Dean forwarded-to-me list', $dean, route('dean.applications.index', absolute: false)],
            ['Inbox (Admin Officer)', $admin, route('admin.inbox', absolute: false)],
            ['Inbox (HOD)', $hod, route('hod.inbox', absolute: false)],
            ['Admin dashboard', $admin, route('admin.dashboard', absolute: false)],
            ['HOD dashboard', $hod, route('hod.dashboard', absolute: false)],
            ['Dean dashboard', $dean, route('dean.dashboard', absolute: false)],
            ['Super Admin dashboard', User::query()->role('super_admin')->orderBy('id')->firstOrFail(), route('super-admin.dashboard', absolute: false)],
            ['Insights, Admin Officer (cold)', $admin, route('admin.insights', absolute: false), true],
            ['Insights, Admin Officer, all time (cold)', $admin, route('admin.insights', ['range' => 'all'], false), true],
            ['Insights, HOD (cold)', $hod, route('hod.insights', absolute: false), true],
            ['Insights, Dean faculty (cold)', $dean, route('dean.insights', absolute: false), true],
            ['Insights, Dean all time (cold)', $dean, route('dean.insights', ['range' => 'all'], false), true],
            ['Insights, Admin Officer (cached)', $admin, route('admin.insights', absolute: false)],
        ];

        $rows = [];
        $slowest = [];

        foreach (Insights::roles() as $role) {
            Insights::setEnabledForRole($role, true);
        }

        foreach ($cases as $case) {
            [$label, $user, $path] = $case;
            $cold = $case[3] ?? false;

            $this->request($user, $path);

            $runs = [];
            for ($i = 0; $i < 3; $i++) {
                if ($cold) {
                    Cache::flush();
                }

                $runs[] = $this->measure($user, $path);
            }

            usort($runs, fn (array $a, array $b) => $a['ms'] <=> $b['ms']);
            $median = $runs[1];
            $queryMs = array_sum(array_column($median['queries'], 'ms'));
            $rows[] = [$label, $median['status'], round($median['ms']).' ms', count($median['queries']), round($queryMs).' ms'];

            foreach ($runs as $run) {
                foreach ($run['queries'] as $query) {
                    $key = $label.'|'.$query['sql'];
                    $slowest[$key] = ['page' => $label, 'sql' => $query['sql'], 'ms' => max($slowest[$key]['ms'] ?? 0, $query['ms'])];
                }
            }
        }

        $this->newLine();
        $this->table(['Page', 'HTTP', 'Median time', 'Queries', 'Query time'], $rows);

        usort($slowest, fn (array $a, array $b) => $b['ms'] <=> $a['ms']);
        $this->components->info('5 slowest queries');
        foreach (array_slice($slowest, 0, 5) as $n => $query) {
            $this->line(sprintf('%d. %.1f ms  [%s]', $n + 1, $query['ms'], $query['page']));
            $this->line('   '.mb_substr($query['sql'], 0, 400));
        }
    }

    /**
     * One timed request with every query it ran.
     *
     * @return array{ms: float, status: int, queries: list<array{page: string, sql: string, ms: float}>}
     */
    private function measure(User $user, string $path): array
    {
        $this->recorded = [];
        $start = hrtime(true);
        $status = $this->request($user, $path);
        $elapsed = (hrtime(true) - $start) / 1e6;

        return ['ms' => $elapsed, 'status' => $status, 'queries' => $this->takeRecorded()];
    }

    /**
     * @return list<array{page: string, sql: string, ms: float}>
     */
    private function takeRecorded(): array
    {
        $queries = $this->recorded ?? [];
        $this->recorded = null;

        return $queries;
    }

    private function request(User $user, string $path): int
    {
        auth()->guard('web')->setUser($user);

        return $this->laravel->make(Kernel::class)->handle(Request::create($path, 'GET'))->getStatusCode();
    }

    private function studentUser(mixed $studentId): User
    {
        return User::query()->where('id', DB::table('students')->where('id', $studentId)->value('user_id'))->firstOrFail();
    }

    private function interpolate(QueryExecuted $query): string
    {
        $bindings = $query->connection->prepareBindings($query->bindings);

        return preg_replace_callback('/\?/', function () use (&$bindings, $query) {
            $value = array_shift($bindings);

            return is_numeric($value) ? (string) $value : $query->connection->getPdo()->quote((string) $value);
        }, $query->sql) ?? $query->sql;
    }
}
