<?php

namespace App\Enums;

enum CorrespondenceType: string
{
    case Forward = 'forward';
    case Reply = 'reply';
    case Remark = 'remark';
    case LoggedReply = 'logged_reply';
    case ImportedEmail = 'imported_email';

    public function label(): string
    {
        return match ($this) {
            self::Forward => 'Forward',
            self::Reply => 'Reply',
            self::Remark => 'Remark',
            self::LoggedReply => 'Logged reply',
            self::ImportedEmail => 'Email reply',
        };
    }
}
