<?php

namespace App\Support\Mailbox;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Builds the MIME email for a new message, reply, reply all or forward.
 * Every header value is checked for control characters first. For a reply
 * or forward the quoted original is added here, at send time, so it never
 * has to sit in the browser.
 */
class OutgoingMailBuilder
{
    public const MODE_NEW = 'new';

    public const MODE_REPLY = 'reply';

    public const MODE_REPLY_ALL = 'replyAll';

    public const MODE_FORWARD = 'forward';

    public const MODES = [self::MODE_NEW, self::MODE_REPLY, self::MODE_REPLY_ALL, self::MODE_FORWARD];

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     * @param  list<array{name: string, mime: string, bytes: string}>  $attachments
     *
     * @throws InvalidOutgoingMail
     */
    public function build(
        string $fromAddress,
        string $fromName,
        array $to,
        array $cc,
        array $bcc,
        string $subject,
        string $body,
        string $mode = self::MODE_NEW,
        ?OriginalMessage $original = null,
        array $attachments = [],
    ): Email {
        OutgoingAddresses::assertNoControlCharacters($subject);

        if (str_contains($body, "\0")) {
            throw new InvalidOutgoingMail(__('The message contains characters that cannot be sent.'));
        }

        $email = (new Email)
            ->from(new Address($fromAddress, preg_replace('/[\x00-\x1F\x7F"<>]+/', ' ', $fromName) ?: $fromAddress))
            ->subject($subject)
            ->text($this->bodyWithQuote($body, $mode, $original));

        foreach (['to' => $to, 'cc' => $cc, 'bcc' => $bcc] as $field => $list) {
            foreach ($list as $address) {
                if (! OutgoingAddresses::isValid($address)) {
                    throw new InvalidOutgoingMail(__('":address" is not a valid email address.', ['address' => mb_strimwidth($address, 0, 60, '…')]));
                }
            }

            if ($list !== []) {
                $email->{$field}(...$list);
            }
        }

        if ($original !== null && in_array($mode, [self::MODE_REPLY, self::MODE_REPLY_ALL], true) && $original->rfcMessageId !== null) {
            $email->getHeaders()->addIdHeader('In-Reply-To', trim($original->rfcMessageId, '<>'));
            $email->getHeaders()->addTextHeader('References', trim($original->references.' '.$original->rfcMessageId));
        }

        foreach ($attachments as $attachment) {
            $email->attach($attachment['bytes'], $this->fileName($attachment['name']), $attachment['mime']);
        }

        return $email;
    }

    /**
     * The recipients a reply or reply all starts with, never including
     * the user's own address.
     *
     * @return array{to: list<string>, cc: list<string>}
     */
    public function replyRecipients(OriginalMessage $original, string $mode, string $ownAddress): array
    {
        $own = strtolower($ownAddress);
        $to = $original->replyTo !== [] ? $original->replyTo : [$original->fromAddress];
        $to = array_values(array_filter($to, fn (string $address): bool => $address !== $own));

        if ($to === []) {
            $to = [$original->fromAddress];
        }

        if ($mode !== self::MODE_REPLY_ALL) {
            return ['to' => $to, 'cc' => []];
        }

        $cc = array_values(array_diff(
            array_unique([...$original->to, ...$original->cc]),
            [$own, ...$to],
        ));

        return ['to' => $to, 'cc' => $cc];
    }

    public function prefixedSubject(string $subject, string $mode): string
    {
        $prefix = $mode === self::MODE_FORWARD ? 'Fwd: ' : 'Re: ';
        $pattern = $mode === self::MODE_FORWARD ? '/^\s*(fwd?|fw):/i' : '/^\s*re:/i';

        return preg_match($pattern, $subject) === 1 ? $subject : $prefix.$subject;
    }

    private function bodyWithQuote(string $body, string $mode, ?OriginalMessage $original): string
    {
        if ($original === null) {
            return $body;
        }

        if ($mode === self::MODE_FORWARD) {
            $header = "---------- Forwarded message ---------\n"
                .'From: '.$this->who($original)."\n"
                .'Date: '.$original->date."\n"
                .'Subject: '.$original->subject."\n"
                .'To: '.implode(', ', $original->to)."\n";

            return rtrim($body)."\n\n".$header."\n".$original->text;
        }

        if (! in_array($mode, [self::MODE_REPLY, self::MODE_REPLY_ALL], true)) {
            return $body;
        }

        $quoted = implode("\n", array_map(fn (string $line): string => '> '.$line, explode("\n", $original->text)));

        return rtrim($body)."\n\nOn {$original->date}, ".$this->who($original)." wrote:\n".$quoted;
    }

    private function who(OriginalMessage $original): string
    {
        return $original->fromName !== '' ? $original->fromName.' <'.$original->fromAddress.'>' : $original->fromAddress;
    }

    private function fileName(string $name): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\"]+/', ' ', basename(str_replace('\\', '/', $name))));

        return $clean !== '' ? $clean : 'attachment';
    }
}
