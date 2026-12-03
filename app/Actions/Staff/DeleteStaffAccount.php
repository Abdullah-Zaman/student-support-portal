<?php

namespace App\Actions\Staff;

use App\Models\User;
use App\Support\Gmail\GmailSender;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Permanently deletes an Admin Officer, HOD or Dean account together with
 * their Gmail connection, sessions and notifications. The account is kept
 * (and nothing is deleted) when the person already has history in the
 * portal, such as messages, notes, forwards or remarks, because that
 * history must not be lost: suspend the account instead.
 */
class DeleteStaffAccount
{
    public function __construct(private GmailSender $gmail) {}

    /**
     * @throws ValidationException when the account still has history
     */
    public function handle(User $actor, User $staff): void
    {
        $account = $staff->googleAccount()->first();
        $summary = [
            'name' => $staff->name,
            'email' => $staff->email,
            'roles' => $staff->getRoleNames()->all(),
        ];

        try {
            DB::transaction(function () use ($staff): void {
                DB::table('sessions')->where('user_id', $staff->id)->delete();
                DB::table('notifications')
                    ->where('notifiable_type', $staff->getMorphClass())
                    ->where('notifiable_id', $staff->id)
                    ->delete();
                DB::table('password_reset_tokens')->where('email', $staff->email)->delete();

                $staff->delete();
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) !== '23000') {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'delete' => __('This account has activity in the portal and cannot be deleted. Suspend it instead.'),
            ]);
        }

        if ($account !== null) {
            $this->gmail->revoke($account);
        }

        activity()
            ->causedBy($actor)
            ->withProperties($summary)
            ->log('staff account deleted');
    }
}
