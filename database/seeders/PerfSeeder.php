<?php

namespace Database\Seeders;

use App\Enums\ApplicationEventType;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Enums\ForwardTarget;
use App\Enums\MessageType;
use App\Enums\RemarkType;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Bulk data for local load checks, written by `php artisan perf:seed` into
 * the separate perf database only.
 *
 * Everything goes in with plain multi-row inserts, so no model event,
 * observer, notification, mail or queued job can fire: the seeder cannot
 * send an email or queue a job. Run it after the base seeders.
 */
class PerfSeeder extends Seeder
{
    private const CHUNK = 1000;

    private const FIRST_NAMES = ['Ahmed', 'Ali', 'Hassan', 'Usman', 'Bilal', 'Hamza', 'Zain', 'Fahad', 'Saad', 'Umar', 'Ayesha', 'Fatima', 'Hina', 'Sana', 'Maryam', 'Zainab', 'Noor', 'Iqra', 'Laiba', 'Areeba'];

    private const LAST_NAMES = ['Khan', 'Malik', 'Butt', 'Sheikh', 'Chaudhry', 'Raza', 'Hussain', 'Siddiqui', 'Qureshi', 'Mirza', 'Iqbal', 'Ansari', 'Javed', 'Rehman', 'Farooq'];

    private const BATCHES = ['F21', 'S22', 'F22', 'S23', 'F23', 'S24', 'F24', 'S25', 'F25'];

    private const PROGRAM_WEIGHTS = ['BSSE' => 40, 'BSAI' => 30, 'BSDS' => 30];

    private const SENTENCES = [
        'I would like to request your help with this matter.',
        'I have already visited the concerned office but the issue is not resolved.',
        'Kindly review my case and let me know what documents are required.',
        'This has been affecting my studies for the last few weeks.',
        'I have attached the relevant details for your reference.',
        'Please guide me about the next steps in this regard.',
        'I am a regular student and have no pending dues at the moment.',
        'The deadline for this is close, so an early reply would be appreciated.',
    ];

    /**
     * Status reached after submission, in order, for each final status.
     *
     * @var array<string, list<string>>
     */
    private const STATUS_PATHS = [
        'submitted' => [],
        'under_review' => ['under_review'],
        'info_required' => ['under_review', 'info_required'],
        'in_progress' => ['under_review', 'in_progress'],
        'resolved' => ['under_review', 'in_progress', 'resolved'],
        'closed' => ['under_review', 'in_progress', 'resolved', 'closed'],
        'rejected' => ['under_review', 'rejected'],
    ];

    /**
     * @var array<string, int>
     */
    private const STATUS_WEIGHTS = [
        'submitted' => 20, 'under_review' => 20, 'info_required' => 10, 'in_progress' => 15,
        'resolved' => 10, 'closed' => 15, 'rejected' => 10,
    ];

    /**
     * @var array<string, int>
     */
    private const PRIORITY_WEIGHTS = ['low' => 10, 'normal' => 65, 'high' => 18, 'urgent' => 7];

    /** @var array<string, list<string>> */
    private array $columns = [];

    /** @var array<int, int> student id => user id */
    private array $studentUserIds = [];

    private string $morphClass;

    private Carbon $now;

    public function __construct(private int $studentCount = 5000, private int $applicationCount = 25000) {}

    public function run(): void
    {
        mt_srand(20261105);
        $this->now = Carbon::now();
        $this->morphClass = (new User)->getMorphClass();

        $department = Department::query()->where('code', 'SE')->firstOrFail();
        $this->seedStudents($department);
        $this->seedApplications($department);
    }

    private function seedStudents(Department $department): void
    {
        $this->info("Seeding {$this->studentCount} students...");

        $password = Hash::make(config('seeding.default_password'));
        $studentRoleId = Role::findByName(RoleName::Student->value)->id;
        $programs = Program::query()->whereIn('code', array_keys(self::PROGRAM_WEIGHTS))->pluck('id', 'code')->all();
        $now = $this->now->toDateTimeString();

        foreach (array_chunk(range(0, $this->studentCount - 1), 500) as $indexes) {
            $users = [];
            $profiles = [];

            foreach ($indexes as $i) {
                $programCode = $this->weighted(self::PROGRAM_WEIGHTS);
                $batch = self::BATCHES[$i % count(self::BATCHES)];
                $registrationNo = sprintf('SU92-%sM-%s-%d', $programCode, $batch, intdiv($i, count(self::BATCHES)) + 1);

                $users[] = [
                    'name' => self::FIRST_NAMES[$i % count(self::FIRST_NAMES)].' '.self::LAST_NAMES[intdiv($i, 7) % count(self::LAST_NAMES)],
                    'email' => strtolower($registrationNo).config('students.email_domain'),
                    'password' => $password,
                    'email_verified_at' => $now,
                    'department_id' => $department->id,
                    'status' => UserStatus::Active->value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $profiles[$users[array_key_last($users)]['email']] = [
                    'registration_no' => $registrationNo,
                    'registration_no_normalized' => Student::normalizeRegistrationNo($registrationNo),
                    'program_id' => $programs[$programCode],
                    'batch' => $batch,
                    'onboarding_exempt' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $this->insert('users', $users);
            $userIds = DB::table('users')->whereIn('email', array_keys($profiles))->pluck('id', 'email')->all();

            $this->insert('model_has_roles', array_map(fn (int $id) => [
                'role_id' => $studentRoleId, 'model_type' => $this->morphClass, 'model_id' => $id,
            ], array_values($userIds)));

            $rows = [];
            foreach ($profiles as $email => $profile) {
                $rows[] = ['user_id' => $userIds[$email]] + $profile;
            }
            $this->insert('students', $rows);
        }

        $this->studentUserIds = DB::table('students')->pluck('user_id', 'id')->all();
    }

    private function seedApplications(Department $department): void
    {
        $this->info("Seeding {$this->applicationCount} applications with events, messages, correspondence and notifications...");

        $categoryIds = DB::table('application_categories')->where('department_id', $department->id)->pluck('id')->all();
        $adminId = $this->staffId('admin_officer');
        $hodId = $this->staffId('hod');
        $deanId = $this->staffId('dean');
        $studentIds = array_keys($this->studentUserIds);

        $secondsBack = 300 * 86400;
        $offsets = [];
        for ($i = 0; $i < $this->applicationCount; $i++) {
            $offsets[] = mt_rand(3600, $secondsBack);
        }
        rsort($offsets);

        $sequences = [];
        $created = 0;

        foreach (array_chunk($offsets, self::CHUNK) as $chunkOffsets) {
            $applications = [];
            $plans = [];

            foreach ($chunkOffsets as $offset) {
                $createdAt = $this->now->copy()->subSeconds($offset);
                $year = $createdAt->year;
                $sequences[$year] = ($sequences[$year] ?? 0) + 1;
                $applicationNo = sprintf('%s-%d-%06d', $department->code, $year, $sequences[$year]);

                $studentId = $studentIds[(int) (count($studentIds) * (mt_rand() / (mt_getrandmax() + 1)) ** 1.6)];
                $status = $this->weighted(self::STATUS_WEIGHTS);
                $path = self::STATUS_PATHS[$status];
                $eventTimes = $this->eventTimes($createdAt, count($path));
                $lastAt = $path === [] ? $createdAt : $eventTimes[count($path) - 1];
                $isFinished = in_array($status, ['resolved', 'closed', 'rejected'], true);
                $hasCorrespondence = $status !== 'submitted' && mt_rand(1, 100) <= 40;
                $pair = $hasCorrespondence ? $this->weighted(['admin_hod' => 70, 'admin_dean' => 20, 'hod_dean' => 10]) : null;

                $applications[$applicationNo] = [
                    'application_no' => $applicationNo,
                    'student_id' => $studentId,
                    'department_id' => $department->id,
                    'category_id' => $categoryIds[array_rand($categoryIds)],
                    'subject' => Str::limit(self::SENTENCES[mt_rand(0, 7)], 95, ''),
                    'body' => implode(' ', array_map(fn () => self::SENTENCES[mt_rand(0, 7)], range(1, mt_rand(2, 5)))),
                    'semester_at_submission' => mt_rand(1, 8),
                    'priority' => $this->weighted(self::PRIORITY_WEIGHTS),
                    'status' => $status,
                    'forwarded_to' => match ($pair) {
                        'admin_hod' => ForwardTarget::Hod->value,
                        'admin_dean', 'hod_dean' => ForwardTarget::Dean->value,
                        default => null,
                    },
                    'resolution_note' => in_array($status, ['resolved', 'closed'], true) ? 'Resolved with the concerned office.' : null,
                    'rejection_reason' => $status === 'rejected' ? 'The request is outside the department scope.' : null,
                    'resolved_at' => in_array($status, ['resolved', 'closed'], true) ? $eventTimes[2]->toDateTimeString() : null,
                    'closed_at' => $status === 'closed' ? $lastAt->toDateTimeString() : null,
                    'finished_at' => $isFinished ? $lastAt->toDateTimeString() : null,
                    'created_at' => $createdAt->toDateTimeString(),
                    'updated_at' => $lastAt->toDateTimeString(),
                ];
                $plans[$applicationNo] = ['createdAt' => $createdAt, 'path' => $path, 'eventTimes' => $eventTimes, 'pair' => $pair, 'status' => $status, 'studentId' => $studentId];
            }

            $this->insert('applications', array_values($applications));
            $ids = DB::table('applications')->whereIn('application_no', array_keys($applications))->pluck('id', 'application_no')->all();

            $this->seedRelatedRows($plans, $ids, $adminId, $hodId, $deanId);

            $created += count($applications);
            $this->info("  {$created} applications");
        }

        foreach ($sequences as $year => $last) {
            $this->insert('application_counters', [[
                'department_id' => $department->id, 'year' => $year, 'last_number' => $last,
                'created_at' => $this->now->toDateTimeString(), 'updated_at' => $this->now->toDateTimeString(),
            ]]);
        }
    }

    /**
     * Events, messages, correspondence and notifications for one chunk of
     * freshly inserted applications.
     *
     * @param  array<string, array{createdAt: Carbon, path: list<string>, eventTimes: list<Carbon>, pair: string|null, status: string, studentId: int}>  $plans
     * @param  array<string, int>  $ids  application number => id
     */
    private function seedRelatedRows(array $plans, array $ids, int $adminId, int $hodId, int $deanId): void
    {
        $events = [];
        $messages = [];
        $conversations = [];
        $notifications = [];

        foreach ($plans as $applicationNo => $plan) {
            $applicationId = $ids[$applicationNo];
            $studentUserId = $this->studentUserIds[$plan['studentId']];
            $createdAt = $plan['createdAt'];

            $events[] = $this->eventRow($applicationId, $studentUserId, ApplicationEventType::Submitted, null, 'submitted', $createdAt);
            $notifications[] = $this->notificationRow($adminId, 'NewApplicationSubmitted', $applicationId, $applicationNo, 'admin', "New application {$applicationNo}.", $createdAt, mt_rand(1, 100) <= 70);
            $notifications[] = $this->notificationRow($studentUserId, 'ApplicationSubmitted', $applicationId, $applicationNo, 'student', "Your application {$applicationNo} was submitted.", $createdAt, true);

            $from = 'submitted';
            foreach ($plan['path'] as $step => $to) {
                $at = $plan['eventTimes'][$step];
                $events[] = $this->eventRow($applicationId, $adminId, ApplicationEventType::StatusChanged, $from, $to, $at);
                $notifications[] = $this->notificationRow($studentUserId, 'ApplicationStatusChanged', $applicationId, $applicationNo, 'student', "Application {$applicationNo} is now ".str_replace('_', ' ', $to).'.', $at, $at->lt($this->now->copy()->subDays(10)) || mt_rand(0, 1) === 1);
                $from = $to;
            }

            if (mt_rand(1, 100) <= 20) {
                $events[] = $this->eventRow($applicationId, $adminId, ApplicationEventType::PriorityChanged, 'normal', 'high', $createdAt->copy()->addHours(2));
            }
            if (mt_rand(1, 100) <= 15) {
                $events[] = $this->eventRow($applicationId, $studentUserId, ApplicationEventType::AttachmentUploaded, null, null, $createdAt->copy()->addMinutes(1));
            }

            if ($plan['status'] !== 'submitted' && mt_rand(1, 100) <= 60) {
                $this->messageRows($messages, $events, $notifications, $applicationId, $applicationNo, $adminId, $studentUserId, $createdAt);
            }

            if ($plan['pair'] !== null) {
                $conversations[$applicationId] = $plan['pair'];
                $events[] = $this->eventRow($applicationId, $adminId, ApplicationEventType::Forwarded, null, $plan['pair'] === 'admin_hod' ? 'hod' : 'dean', $createdAt->copy()->addDay());
            }
        }

        $this->insert('application_events', $events);
        $this->insert('application_messages', $messages);
        $this->seedCorrespondence($conversations, $plans, $ids, $adminId, $hodId, $deanId, $notifications);
        $this->insert('notifications', $notifications);
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $events
     * @param  list<array<string, mixed>>  $notifications
     */
    private function messageRows(array &$messages, array &$events, array &$notifications, int $applicationId, string $applicationNo, int $adminId, int $studentUserId, Carbon $createdAt): void
    {
        $at = $createdAt->copy();
        $count = mt_rand(1, 4);

        for ($i = 0; $i < $count; $i++) {
            $at = $at->copy()->addHours(mt_rand(2, 30));
            if ($at->gt($this->now)) {
                break;
            }

            $type = [MessageType::Message, MessageType::InfoRequest, MessageType::DocumentRequest][mt_rand(0, 2)];
            $messages[] = $this->messageRow($applicationId, $adminId, $type, 'Please review the update on your application.', $at, true);
            $events[] = $this->eventRow($applicationId, $adminId, $type === MessageType::Message ? ApplicationEventType::MessageSent : ApplicationEventType::InfoRequested, null, null, $at);
            $notifications[] = $this->notificationRow($studentUserId, 'AdminMessageReceived', $applicationId, $applicationNo, 'student', "New message on {$applicationNo}.", $at, mt_rand(0, 1) === 1);

            if ($type !== MessageType::Message && mt_rand(1, 100) <= 70) {
                $responseAt = $at->copy()->addHours(mt_rand(1, 20));
                if ($responseAt->lte($this->now)) {
                    $messages[] = $this->messageRow($applicationId, $studentUserId, MessageType::StudentResponse, 'Here is the information you asked for.', $responseAt, mt_rand(0, 2) > 0);
                    $events[] = $this->eventRow($applicationId, $studentUserId, ApplicationEventType::StudentResponded, null, null, $responseAt);
                }
            }
        }
    }

    /**
     * One conversation per application with a forward, a reply and
     * sometimes a remark, readable by both portal parties.
     *
     * @param  array<int, string>  $conversations  application id => pair
     * @param  array<string, array{createdAt: Carbon, path: list<string>, eventTimes: list<Carbon>, pair: string|null, status: string, studentId: int}>  $plans
     * @param  array<string, int>  $ids
     * @param  list<array<string, mixed>>  $notifications
     */
    private function seedCorrespondence(array $conversations, array $plans, array $ids, int $adminId, int $hodId, int $deanId, array &$notifications): void
    {
        if ($conversations === []) {
            return;
        }

        $parties = [
            'admin_hod' => [CorrespondenceParty::AdminOfficer, $adminId, CorrespondenceParty::Hod, $hodId],
            'admin_dean' => [CorrespondenceParty::AdminOfficer, $adminId, CorrespondenceParty::Dean, $deanId],
            'hod_dean' => [CorrespondenceParty::Hod, $hodId, CorrespondenceParty::Dean, $deanId],
        ];
        $now = $this->now->toDateTimeString();

        $this->insert('correspondence_conversations', array_map(fn (string $pair, int $applicationId) => [
            'application_id' => $applicationId,
            'party_a' => $parties[$pair][0]->value,
            'party_b' => $parties[$pair][2]->value,
            'created_at' => $now,
            'updated_at' => $now,
        ], $conversations, array_keys($conversations)));

        $conversationIds = DB::table('correspondence_conversations')->whereIn('application_id', array_keys($conversations))->pluck('id', 'application_id')->all();
        $createdAtByApplication = [];
        foreach ($plans as $applicationNo => $plan) {
            $createdAtByApplication[$ids[$applicationNo]] = $plan['createdAt'];
        }

        $rows = [];
        foreach ($conversations as $applicationId => $pair) {
            [$partyA, $userA, $partyB, $userB] = $parties[$pair];
            $at = $createdAtByApplication[$applicationId]->copy()->addDay();
            $sequence = [[CorrespondenceType::Forward, $partyA, $userA, $partyB, $userB, null], [CorrespondenceType::Reply, $partyB, $userB, $partyA, $userA, null]];
            if (mt_rand(0, 1) === 1) {
                $sequence[] = [CorrespondenceType::Remark, $partyB, $userB, $partyA, $userA, [RemarkType::Recommended, RemarkType::NotRecommended, RemarkType::Comment][mt_rand(0, 2)]];
            }

            foreach ($sequence as $n => [$type, $fromParty, $fromUser, $toParty, $toUser, $remark]) {
                $at = $at->copy()->addHours(mt_rand(1, 24));
                if ($at->gt($this->now)) {
                    break;
                }
                $isLast = $n === count($sequence) - 1;
                $rows[] = [
                    'application_id' => $applicationId,
                    'conversation_id' => $conversationIds[$applicationId],
                    'type' => $type->value,
                    'author_id' => $fromUser,
                    'from_party' => $fromParty->value,
                    'from_user_id' => $fromUser,
                    'to_party' => $toParty->value,
                    'to_user_id' => $toUser,
                    'remark_type' => $remark?->value,
                    'body' => 'Please see the application and advise on the next step.',
                    'email_status' => CorrespondenceEmailStatus::NotEmailed->value,
                    'idempotency_key' => (string) Str::uuid(),
                    'seen_at' => $isLast && mt_rand(1, 100) <= 40 ? null : $at->copy()->addMinutes(30)->toDateTimeString(),
                    'is_imported' => 0,
                    'created_at' => $at->toDateTimeString(),
                ];
                if ($isLast) {
                    $notifications[] = $this->notificationRow($toUser, 'CorrespondenceReceived', $applicationId, '', 'admin', 'New correspondence on an application.', $at, mt_rand(0, 1) === 1);
                }
            }
        }

        $this->insert('correspondence_messages', $rows);

        $messageIds = DB::table('correspondence_messages')
            ->whereIn('application_id', array_keys($conversations))
            ->get(['id', 'from_user_id', 'to_user_id']);

        $participants = [];
        foreach ($messageIds as $message) {
            foreach (array_unique([$message->from_user_id, $message->to_user_id]) as $userId) {
                $participants[] = ['correspondence_message_id' => $message->id, 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        $this->insert('correspondence_message_participants', $participants);
    }

    /**
     * @return array<string, mixed>
     */
    private function eventRow(int $applicationId, int $userId, ApplicationEventType $type, ?string $from, ?string $to, Carbon $at): array
    {
        return [
            'application_id' => $applicationId,
            'user_id' => $userId,
            'event_type' => $type->value,
            'from_value' => $from,
            'to_value' => $to,
            'visible_to_student' => 1,
            'created_at' => $at->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function messageRow(int $applicationId, int $senderId, MessageType $type, string $body, Carbon $at, bool $isRead): array
    {
        return [
            'application_id' => $applicationId,
            'sender_id' => $senderId,
            'type' => $type->value,
            'body' => $body,
            'read_at' => $isRead ? $at->copy()->addHour()->toDateTimeString() : null,
            'created_at' => $at->toDateTimeString(),
            'updated_at' => $at->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationRow(int $userId, string $class, int $applicationId, string $applicationNo, string $area, string $message, Carbon $at, bool $isRead): array
    {
        $route = $area === 'admin' ? 'admin.applications.show' : 'student.applications.show';

        return [
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\'.$class,
            'notifiable_type' => $this->morphClass,
            'notifiable_id' => $userId,
            'data' => json_encode([
                'application_id' => $applicationId,
                'application_no' => $applicationNo,
                'message' => $message,
                'url' => route($route, $applicationId),
            ]),
            'read_at' => $isRead ? $at->copy()->addHours(3)->toDateTimeString() : null,
            'created_at' => $at->toDateTimeString(),
            'updated_at' => $at->toDateTimeString(),
        ];
    }

    /**
     * Increasing times after $from for each step, never later than now.
     * Always at least three entries so resolved_at can read index 2.
     *
     * @return list<Carbon>
     */
    private function eventTimes(Carbon $from, int $steps): array
    {
        $times = [];
        $at = $from->copy();
        for ($i = 0; $i < max($steps, 3); $i++) {
            $at = $at->copy()->addHours(mt_rand(3, 60));
            $times[] = $at->gt($this->now) ? $this->now->copy() : $at;
        }

        return $times;
    }

    /**
     * @param  array<string, int>  $weights
     */
    private function weighted(array $weights): string
    {
        $pick = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            $pick -= $weight;
            if ($pick <= 0) {
                return (string) $key;
            }
        }

        return (string) array_key_first($weights);
    }

    private function staffId(string $role): int
    {
        return (int) User::query()->role($role)->orderBy('id')->value('id');
    }

    /**
     * Insert in chunks, keeping only columns the table really has.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function insert(string $table, array $rows): void
    {
        $this->columns[$table] ??= Schema::getColumnListing($table);
        $allowed = array_flip($this->columns[$table]);

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table($table)->insert(array_map(fn (array $row) => array_intersect_key($row, $allowed), $chunk));
        }
    }

    private function info(string $message): void
    {
        $this->command->info($message);
    }
}
