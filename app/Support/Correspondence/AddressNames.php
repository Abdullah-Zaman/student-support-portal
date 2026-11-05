<?php

namespace App\Support\Correspondence;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\CorrespondenceParty;
use App\Models\Application;
use App\Models\OfficeContact;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Friendly names for email addresses on an application's staff messages:
 * the portal staff role, the Registrar, an office contact or the
 * application's student. Unknown addresses get no name, so callers show
 * them as they are.
 */
class AddressNames
{
    /**
     * @param  Application|iterable<Application>  $applications  with student.user loaded when several
     * @param  array<int, string|null>  $addresses
     * @return array<string, string> lower case address => name
     */
    public function for(Application|iterable $applications, array $addresses): array
    {
        $addresses = array_values(array_unique(array_map(
            fn (string $address) => mb_strtolower(trim($address)),
            array_filter($addresses, fn (?string $address) => $address !== null && trim($address) !== ''),
        )));

        if ($addresses === []) {
            return [];
        }

        $names = [];

        foreach (OfficeContact::query()->with('office')->whereIn(DB::raw('LOWER(email)'), $addresses)->orderBy('is_active')->get() as $contact) {
            $names[mb_strtolower($contact->email)] = $contact->name.($contact->office !== null ? ' ('.$contact->office->name.')' : '');
        }

        foreach ($applications instanceof Application ? [$applications] : $applications as $application) {
            $student = $application->student?->user;

            if ($student !== null) {
                $names[mb_strtolower($student->email)] = $student->name;
            }
        }

        $registrar = ForwardApplication::registrarEmail();

        if ($registrar !== null) {
            $names[mb_strtolower($registrar)] = ForwardApplication::registrarName() ?? __(CorrespondenceParty::Registrar->label());
        }

        $staff = User::query()
            ->where(fn ($query) => $query
                ->whereIn(DB::raw('LOWER(email)'), $addresses)
                ->orWhereIn(DB::raw('LOWER(mail_to_email)'), $addresses)
                ->orWhereHas('googleAccount', fn ($account) => $account->whereIn(DB::raw('LOWER(google_email)'), $addresses)))
            ->with(['googleAccount', 'roles'])
            ->get();

        foreach ($staff as $member) {
            $party = CorrespondenceParty::forRole($member->staffRole());

            if ($party === null) {
                continue;
            }

            foreach ([$member->email, $member->mail_to_email, $member->googleAccount?->google_email] as $address) {
                if ($address !== null && $address !== '') {
                    $names[mb_strtolower($address)] = __($party->label());
                }
            }
        }

        return $names;
    }
}
