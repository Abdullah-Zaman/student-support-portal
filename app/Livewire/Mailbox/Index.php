<?php

namespace App\Livewire\Mailbox;

use App\Models\User;
use App\Support\Gmail\GmailNotConnected;
use App\Support\Gmail\MailboxClient;
use App\Support\Mailbox\SenderCheck;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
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

    private const PAGE_SIZE = 20;

    #[Url(as: 'folder')]
    public string $folder = 'inbox';

    public string $search = '';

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

        if (preg_match('/^[A-Za-z0-9]{1,64}$/', $threadId) !== 1) {
            return;
        }

        $this->openThreadId = $threadId;
        unset($this->thread);

        $thread = $this->thread;

        if ($thread['state'] === 'ok' && array_any($thread['messages'], fn (array $message): bool => $message['unread'] === true)) {
            $this->markThreadRead($threadId);
            unset($this->thread, $this->threads);
        }
    }

    public function closeThread(): void
    {
        $this->guard();

        $this->openThreadId = '';
        unset($this->thread);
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

                if (preg_match('/^[A-Za-z0-9]{1,64}$/', $id) === 1) {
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
                'format' => 'metadata',
                'metadataHeaders' => ['From', 'To', 'Subject', 'Date'],
                'fields' => 'id,messages(id,labelIds,internalDate,payload/headers)',
            ])->json();
        } catch (Throwable $exception) {
            return ['state' => $this->stateFor($exception), 'subject' => '', 'messages' => []];
        }

        $check = new SenderCheck;
        $messages = [];

        foreach ((array) ($data['messages'] ?? []) as $message) {
            $id = (string) ($message['id'] ?? '');

            if (preg_match('/^[A-Za-z0-9]{1,64}$/', $id) !== 1) {
                continue;
            }

            $headers = $this->headers($message);
            [$name, $address] = $this->sender($headers['from'] ?? '');

            $messages[] = [
                'id' => $id,
                'from_name' => $name,
                'from_address' => $address,
                'to' => $headers['to'] ?? '',
                'date' => $this->date($message),
                'unread' => in_array('UNREAD', (array) ($message['labelIds'] ?? []), true),
                'mismatch' => $check->nameDoesNotMatchAddress($name, $address),
                'body_url' => route('mailbox.body', ['message' => $id]),
                'body_url_with_images' => route('mailbox.body', ['message' => $id, 'images' => 1]),
            ];
        }

        $first = $messages === [] ? [] : $this->headers((array) ($data['messages'][0] ?? []));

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

    private function guard(): void
    {
        Gate::authorize('use-mailbox');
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
