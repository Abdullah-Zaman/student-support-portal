<?php

namespace App\Livewire\Mailbox;

use App\Enums\RoleName;
use App\Models\Application;
use App\Models\User;
use App\Support\Gmail\GmailNotConnected;
use App\Support\Gmail\MailboxClient;
use App\Support\Mailbox\ActionThrottle;
use App\Support\Mailbox\MailboxAudit;
use App\Support\Mailbox\ThreadPresenter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\Mime\Address;
use Throwable;

/**
 * The in-portal Gmail mailbox: folders, search, paging and threads, all
 * fetched live from the signed-in user's own Gmail. The component keeps
 * only Gmail IDs and page tokens (locked, so they cannot be tampered with
 * from the browser); no subject, address or body is ever held in its state.
 * Every action re-checks the mailbox gate.
 *
 * @property-read array{state: string, rows: list<array<string, mixed>>, next: string} $threads
 * @property-read array{state: string, subject: string, messages: list<array<string, mixed>>} $thread
 */
#[Title('Mailbox')]
class Index extends Component
{
    public const FOLDERS = [
        'inbox' => ['label' => 'INBOX', 'title' => 'Inbox'],
        'sent' => ['label' => 'SENT', 'title' => 'Sent'],
        'drafts' => ['label' => 'DRAFT', 'title' => 'Drafts'],
        'trash' => ['label' => 'TRASH', 'title' => 'Trash'],
    ];

    /**
     * What each change does and which change reverses it.
     */
    public const ACTIONS = [
        'archive' => ['undo' => 'unarchive', 'notice' => 'Conversation archived.'],
        'trash' => ['undo' => 'restore', 'notice' => 'Conversation moved to Trash.'],
        'restore' => ['undo' => 'trash', 'notice' => 'Conversation restored.'],
    ];

    private const PAGE_SIZE = 20;

    #[Url(as: 'folder')]
    public string $folder = 'inbox';

    public string $search = '';

    public function updatedFolder(): void
    {
        if (! array_key_exists($this->folder, self::FOLDERS)) {
            $this->folder = 'inbox';
        }
    }

    #[Locked]
    public string $activeSearch = '';

    #[Locked]
    public string $pageToken = '';

    /**
     * @var list<string>
     */
    #[Locked]
    public array $previousTokens = [];

    #[Locked]
    public string $openThreadId = '';

    #[Locked]
    public string $undoAction = '';

    #[Locked]
    public string $undoThreadId = '';

    public string $actionError = '';

    public function mount(): void
    {
        $this->guard();

        if (! array_key_exists($this->folder, self::FOLDERS)) {
            $this->folder = 'inbox';
        }
    }

    public function showFolder(string $folder): void
    {
        $this->guard();

        if (! array_key_exists($folder, self::FOLDERS)) {
            return;
        }

        $this->folder = $folder;
        $this->resetList();
    }

    public function runSearch(): void
    {
        $this->guard();
        $this->validate(['search' => ['nullable', 'string', 'max:200']]);

        $this->activeSearch = trim($this->search);
        $this->resetList();
    }

    public function clearSearch(): void
    {
        $this->guard();

        $this->search = '';
        $this->activeSearch = '';
        $this->resetList();
    }

    public function nextPage(string $token): void
    {
        $this->guard();

        if ($token === '' || $token !== $this->threads['next']) {
            return;
        }

        $this->previousTokens[] = $this->pageToken;
        $this->pageToken = $token;
    }

    public function previousPage(): void
    {
        $this->guard();

        if ($this->previousTokens === []) {
            return;
        }

        $this->pageToken = (string) array_pop($this->previousTokens);
    }

    public function openThread(string $threadId): void
    {
        $this->guard();

        if (preg_match('/^[A-Za-z0-9]{1,64}$/D', $threadId) !== 1) {
            return;
        }

        $this->openThreadId = $threadId;
        unset($this->thread);
        MailboxAudit::record($this->user(), 'opened conversation', ['thread_id' => $threadId]);

        $thread = $this->thread;

        if ($thread['state'] === 'ok' && array_any($thread['messages'], fn (array $message): bool => $message['unread'] === true)) {
            $this->markThreadRead($threadId);
            unset($this->thread, $this->threads);
        }
    }

    /**
     * Stars or unstars one message in Gmail. Returns whether Gmail accepted
     * it so the browser can undo its instant change otherwise.
     */
    #[Renderless]
    public function setStar(string $messageId, bool $starred): bool
    {
        $this->guard();

        if (preg_match('/^[A-Za-z0-9]{1,64}$/D', $messageId) !== 1) {
            return false;
        }

        try {
            app(MailboxClient::class)->post($this->user(), 'messages/'.$messageId.'/modify', $starred ? ['addLabelIds' => ['STARRED']] : ['removeLabelIds' => ['STARRED']]);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable) {
            return false;
        }

        MailboxAudit::record($this->user(), $starred ? 'starred message' : 'unstarred message', ['message_id' => $messageId]);

        return true;
    }

    public function closeThread(): void
    {
        $this->guard();

        $this->openThreadId = '';
        unset($this->thread);
    }

    /**
     * Archives the open thread (removes it from the Inbox in Gmail).
     */
    public function archiveThread(): void
    {
        $this->changeOpenThread('archive');
    }

    /**
     * Moves the open thread to Gmail's Trash. Nothing is deleted for good.
     */
    public function trashThread(): void
    {
        $this->changeOpenThread('trash');
    }

    /**
     * Takes the open thread back out of Gmail's Trash.
     */
    public function restoreThread(): void
    {
        $this->changeOpenThread('restore');
    }

    /**
     * Reverses the last archive, trash or restore. It only uses the
     * locked thread id and action saved by that change.
     */
    public function undoLast(): void
    {
        $this->guard();

        $action = $this->undoAction;
        $threadId = $this->undoThreadId;

        $this->dismissUndo();

        if ($threadId === '' || ! array_key_exists($action, self::ACTIONS)) {
            return;
        }

        if ($this->applyThreadAction($threadId, self::ACTIONS[$action]['undo'])) {
            MailboxAudit::record($this->user(), 'undid '.$action, ['thread_id' => $threadId]);
        }

        unset($this->threads, $this->thread);
    }

    #[Renderless]
    public function dismissUndo(): void
    {
        $this->undoAction = '';
        $this->undoThreadId = '';
    }

    private function changeOpenThread(string $action): void
    {
        $this->guard();

        $this->actionError = '';

        if ($this->openThreadId === '' || ! array_key_exists($action, self::ACTIONS)) {
            return;
        }

        $threadId = $this->openThreadId;

        if (! $this->applyThreadAction($threadId, $action)) {
            return;
        }

        MailboxAudit::record($this->user(), match ($action) {
            'archive' => 'archived conversation',
            'trash' => 'trashed conversation',
            default => 'restored conversation',
        }, ['thread_id' => $threadId]);

        $this->undoAction = $action;
        $this->undoThreadId = $threadId;
        $this->openThreadId = '';
        unset($this->threads, $this->thread);
    }

    private function applyThreadAction(string $threadId, string $action): bool
    {
        $client = app(MailboxClient::class);
        $path = 'threads/'.$threadId;

        try {
            match ($action) {
                'archive' => $client->post($this->user(), $path.'/modify', ['removeLabelIds' => ['INBOX']]),
                'unarchive' => $client->post($this->user(), $path.'/modify', ['addLabelIds' => ['INBOX']]),
                'trash' => $client->post($this->user(), $path.'/trash'),
                default => $client->post($this->user(), $path.'/untrash'),
            };
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable) {
            $this->actionError = __('Gmail could not make that change. Try again in a moment.');

            return false;
        }

        return true;
    }

    /**
     * The current page of threads as metadata only.
     *
     * @return array{state: string, rows: list<array<string, mixed>>, next: string}
     */
    #[Computed]
    public function threads(): array
    {
        $this->guard();

        if ($this->folder === 'drafts') {
            return $this->draftRows();
        }

        $query = [
            'labelIds' => self::FOLDERS[$this->folder]['label'],
            'maxResults' => self::PAGE_SIZE,
            'includeSpamTrash' => $this->folder === 'trash' ? 'true' : 'false',
            'fields' => 'threads(id),nextPageToken',
        ];

        if ($this->activeSearch !== '') {
            $query['q'] = $this->activeSearch;
        }

        if ($this->pageToken !== '') {
            $query['pageToken'] = $this->pageToken;
        }

        try {
            $client = app(MailboxClient::class);
            $list = $client->get($this->user(), 'threads', $query)->json();
            $requests = [];

            foreach ((array) ($list['threads'] ?? []) as $item) {
                $id = (string) ($item['id'] ?? '');

                if (preg_match('/^[A-Za-z0-9]{1,64}$/D', $id) === 1) {
                    $requests[$id] = ['path' => 'threads/'.$id, 'query' => [
                        'format' => 'metadata',
                        'metadataHeaders' => ['From', 'Subject', 'Date'],
                        'fields' => 'id,messages(id,labelIds,snippet,internalDate,payload/headers)',
                    ]];
                }
            }

            $rows = [];
            $failure = null;

            foreach ($client->getMany($this->user(), $requests) as $id => $response) {
                if ($response instanceof Response && $response->successful()) {
                    $rows[] = $this->summarize((string) $id, (array) $response->json());
                } else {
                    $failure ??= $response instanceof Response ? $response->toException() : $response;
                }
            }

            if ($rows === [] && $failure !== null) {
                throw $failure;
            }

            return ['state' => $rows === [] ? 'empty' : 'ok', 'rows' => $rows, 'next' => (string) ($list['nextPageToken'] ?? '')];
        } catch (Throwable $exception) {
            return ['state' => $this->stateFor($exception), 'rows' => [], 'next' => ''];
        }
    }

    /**
     * The Drafts folder: Gmail drafts (not threads), each opening in the
     * composer by its draft id. Headers only.
     *
     * @return array{state: string, rows: list<array<string, mixed>>, next: string}
     */
    private function draftRows(): array
    {
        $query = ['maxResults' => self::PAGE_SIZE, 'fields' => 'drafts(id,message(id)),nextPageToken'];

        if ($this->activeSearch !== '') {
            $query['q'] = $this->activeSearch;
        }

        if ($this->pageToken !== '') {
            $query['pageToken'] = $this->pageToken;
        }

        try {
            $client = app(MailboxClient::class);
            $list = $client->get($this->user(), 'drafts', $query)->json();
            $requests = [];
            $draftIds = [];

            foreach ((array) ($list['drafts'] ?? []) as $item) {
                $draftId = (string) ($item['id'] ?? '');
                $messageId = (string) ($item['message']['id'] ?? '');

                if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $draftId) === 1 && preg_match('/^[A-Za-z0-9]{1,64}$/D', $messageId) === 1) {
                    $draftIds[$messageId] = $draftId;
                    $requests[$messageId] = ['path' => 'messages/'.$messageId, 'query' => [
                        'format' => 'metadata',
                        'metadataHeaders' => ['To', 'Subject', 'Date'],
                        'fields' => 'id,snippet,internalDate,payload/headers',
                    ]];
                }
            }

            $rows = [];
            $failure = null;

            foreach ($client->getMany($this->user(), $requests) as $messageId => $response) {
                if ($response instanceof Response && $response->successful()) {
                    $message = (array) $response->json();
                    $headers = $this->headers($message);

                    $rows[] = [
                        'id' => $draftIds[(string) $messageId],
                        'draft' => true,
                        'url' => route('mailbox.compose', ['draft' => $draftIds[(string) $messageId]]),
                        'from' => ($headers['to'] ?? '') !== '' ? Str::limit($headers['to'], 120, '…') : __('(no recipient)'),
                        'subject' => Str::limit((string) ($headers['subject'] ?? ''), 150, '…'),
                        'snippet' => Str::limit(html_entity_decode((string) ($message['snippet'] ?? '')), 140, '…'),
                        'date' => $this->date($message),
                        'count' => 1,
                        'unread' => false,
                    ];
                } else {
                    $failure ??= $response instanceof Response ? $response->toException() : $response;
                }
            }

            if ($rows === [] && $failure !== null) {
                throw $failure;
            }

            return ['state' => $rows === [] ? 'empty' : 'ok', 'rows' => $rows, 'next' => (string) ($list['nextPageToken'] ?? '')];
        } catch (Throwable $exception) {
            return ['state' => $this->stateFor($exception), 'rows' => [], 'next' => ''];
        }
    }

    /**
     * The open thread's messages (headers only). Bodies load separately
     * in sandboxed frames, straight from the body endpoint.
     *
     * @return array{state: string, subject: string, messages: list<array<string, mixed>>}
     */
    #[Computed]
    public function thread(): array
    {
        $this->guard();

        if ($this->openThreadId === '') {
            return ['state' => 'none', 'subject' => '', 'messages' => []];
        }

        try {
            $data = (array) app(MailboxClient::class)->get($this->user(), 'threads/'.$this->openThreadId, [
                'format' => 'full',
                'fields' => 'id,messages(id,labelIds,snippet,internalDate,payload)',
            ])->json();
        } catch (Throwable $exception) {
            return ['state' => $this->stateFor($exception), 'subject' => '', 'messages' => []];
        }

        $presenter = app(ThreadPresenter::class);
        $raw = array_values(array_filter((array) ($data['messages'] ?? []), 'is_array'));
        $addresses = [];

        foreach ($raw as $message) {
            [, $address] = $presenter->sender($presenter->headers((array) ($message['payload'] ?? []))['from'] ?? '');

            if ($address !== '') {
                $addresses[] = strtolower($address);
            }
        }

        $portalUsers = User::query()->whereIn('email', array_unique($addresses))->get()->keyBy(fn (User $user): string => strtolower($user->email));
        $own = (string) $this->user()->googleAccount()->value('google_email');
        $messages = [];

        foreach ($raw as $message) {
            $presented = $presenter->present($message, $own, $portalUsers);

            if ($presented !== null) {
                $messages[] = $presented;
            }
        }

        $messages = $this->withApplicationTags($messages);

        $first = $raw === [] ? [] : $presenter->headers((array) ($raw[0]['payload'] ?? []));

        return [
            'state' => $messages === [] ? 'empty' : 'ok',
            'subject' => (string) ($first['subject'] ?? ''),
            'messages' => $messages,
        ];
    }

    public function render(): View
    {
        $this->guard();

        return view('livewire.mailbox.index');
    }

    /**
     * Keeps only the application numbers this user may see and turns each
     * into a link to "Forwarded to me" built from the number alone; no
     * address from an email is ever used.
     *
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private function withApplicationTags(array $messages): array
    {
        $candidates = array_values(array_unique(array_merge([], ...array_map(fn (array $message): array => $message['application_numbers'], $messages))));
        $role = array_find([RoleName::Hod, RoleName::Dean], fn (RoleName $role): bool => $this->user()->hasRole($role->value));

        $visible = $candidates === [] || $role === null ? [] : Application::query()
            ->withinReviewerScope($this->user())
            ->whereIn('application_no', $candidates)
            ->pluck('application_no')
            ->all();

        return array_map(function (array $message) use ($visible, $role): array {
            $message['application_tags'] = $role === null ? [] : array_map(
                fn (string $number): array => ['number' => $number, 'url' => route($role->value.'.applications.index', ['q' => $number])],
                array_values(array_intersect($message['application_numbers'], $visible)),
            );

            return $message;
        }, $messages);
    }

    private function guard(): void
    {
        Gate::authorize('use-mailbox');
        ActionThrottle::hit($this->user());
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    private function resetList(): void
    {
        $this->pageToken = '';
        $this->previousTokens = [];
        $this->openThreadId = '';
        unset($this->threads, $this->thread);
    }

    private function markThreadRead(string $threadId): void
    {
        try {
            app(MailboxClient::class)->post($this->user(), 'threads/'.$threadId.'/modify', ['removeLabelIds' => ['UNREAD']]);
        } catch (AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable) {
            // Reading still works; the thread simply stays unread in Gmail.
        }
    }

    private function stateFor(Throwable $exception): string
    {
        if ($exception instanceof AuthorizationException) {
            throw $exception;
        }

        if ($exception instanceof GmailNotConnected) {
            return 'reconnect';
        }

        if ($exception instanceof RequestException) {
            $status = $exception->response->status();

            return match (true) {
                $status === 429 || ($status === 403 && str_contains((string) $exception->response->body(), 'ateLimitExceeded')) => 'rate_limit',
                $status === 404 => 'missing',
                default => 'outage',
            };
        }

        return 'outage';
    }

    /**
     * @param  array<string, mixed>  $thread
     * @return array<string, mixed>
     */
    private function summarize(string $id, array $thread): array
    {
        $messages = (array) ($thread['messages'] ?? []);
        $latest = (array) (end($messages) ?: []);
        $headers = $this->headers($latest);
        [$name, $address] = $this->sender($headers['from'] ?? '');
        $unread = collect($messages)->contains(fn ($message): bool => in_array('UNREAD', (array) ($message['labelIds'] ?? []), true));

        return [
            'id' => $id,
            'from' => $name !== '' ? $name : $address,
            'subject' => Str::limit((string) ($headers['subject'] ?? ''), 150, '…'),
            'snippet' => Str::limit(html_entity_decode((string) ($latest['snippet'] ?? '')), 140, '…'),
            'date' => $this->date($latest),
            'count' => count($messages),
            'unread' => $unread,
        ];
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, string> lower-case header name => value
     */
    private function headers(array $message): array
    {
        $headers = [];

        foreach ((array) ($message['payload']['headers'] ?? []) as $header) {
            $name = strtolower((string) ($header['name'] ?? ''));

            if ($name !== '' && ! isset($headers[$name])) {
                $headers[$name] = (string) ($header['value'] ?? '');
            }
        }

        return $headers;
    }

    /**
     * @return array{0: string, 1: string} display name and address
     */
    private function sender(string $from): array
    {
        try {
            $address = Address::create($from);

            return [$address->getName(), $address->getAddress()];
        } catch (Throwable) {
            return [Str::limit($from, 120, ''), ''];
        }
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function date(array $message): string
    {
        $millis = (int) ($message['internalDate'] ?? 0);

        if ($millis <= 0) {
            return '';
        }

        $date = now()->setTimestamp(intdiv($millis, 1000));

        return $date->isToday() ? $date->format('g:i A') : $date->format('j M Y');
    }
}
