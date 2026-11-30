<?php

namespace App\Concerns;

use App\Actions\Applications\ExtendReopenDeadline;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * The "extend student reopen deadline" form shared by the Admin Officer's
 * and the HOD's application views. The using component must have a
 * public Application $application property.
 */
trait ExtendsReopenDeadline
{
    public string $reopen_until_input = '';

    public function extendReopenDeadline(ExtendReopenDeadline $extendReopenDeadline): void
    {
        $this->authorize('extendReopenDeadline', $this->application);

        $current = $this->application->studentReopenDeadline();

        $validated = $this->validate([
            'reopen_until_input' => ['required', 'date_format:Y-m-d', 'after:'.$current->format('Y-m-d')],
        ], [
            'reopen_until_input.after' => __('Choose a date later than the current deadline.'),
        ]);

        $extendReopenDeadline->handle(
            $this->application,
            Auth::user(),
            Carbon::createFromFormat('Y-m-d', $validated['reopen_until_input'], config('app.timezone'))->endOfDay(),
        );

        $this->reset('reopen_until_input');
        $this->application->refresh();

        $this->js("document.querySelector('dialog[data-modal=\"confirm-extend-reopen\"]')?.close()");
        $this->dispatch('modal-close', name: 'confirm-extend-reopen');
        Flux::toast(variant: 'success', text: __('Reopen deadline extended.'));
    }
}
