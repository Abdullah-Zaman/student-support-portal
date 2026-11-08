<div class="flex flex-col gap-6 py-7">
    <x-page-header :title="__('System Settings')" :subtitle="__('Applies immediately across every department.')" />

    <x-panel :title="__('Application form limits')">
        <div class="flex flex-col gap-4 px-[22px] py-5">
            <flux:input type="number" wire:model="subject_max_length" :label="__('Subject max length')" :description="__('Between 50 and 200 characters.')" min="50" max="200" />
            <flux:input type="number" wire:model="body_max_length" :label="__('Body max length')" :description="__('Between 200 and 2000 characters.')" min="200" max="2000" />

            <flux:button variant="primary" class="self-end" wire:click="save">{{ __('Save') }}</flux:button>
        </div>
    </x-panel>

    <x-panel :title="__('Closed applications')">
        <div class="flex flex-col gap-4 px-[22px] py-5">
            <flux:input type="number" wire:model="closed_visible_days_staff" :label="__('Staff: days on Recently closed')" :description="__('How long a finished application stays on the Recently closed tab of the Admin Officer, HOD and Dean. Each person can extend it for themselves. Between 1 and 365.')" min="1" max="365" />
            <flux:input type="number" wire:model="closed_visible_days_student" :label="__('Students: days on Recently closed')" :description="__('How long a finished application stays in the Recently closed section of the student dashboard. It always stays in My applications. Between 1 and 365.')" min="1" max="365" />

            <flux:button variant="primary" class="self-end" wire:click="save">{{ __('Save') }}</flux:button>
        </div>
    </x-panel>

    <x-panel :title="__('Student reopen')">
        <div class="flex flex-col gap-4 px-[22px] py-5">
            <flux:input type="number" wire:model="student_reopen_days" :label="__('Days a student can reopen')" :description="__('A student can reopen their own resolved or closed application for this many days after it was finished. The Admin Officer or HOD can extend it for one application. Between 1 and 365.')" min="1" max="365" />

            <flux:button variant="primary" class="self-end" wire:click="save">{{ __('Save') }}</flux:button>
        </div>
    </x-panel>

    <x-panel :title="__('Student onboarding')">
        <div class="flex flex-col gap-4 px-[22px] py-5">
            <p class="m-0 text-sm text-muted">{{ __('New students finish these steps before they can use the portal. Turning a step off removes it for everyone straight away. With the overall switch off, nobody is held back.') }}</p>
            <flux:switch wire:model="onboarding_enabled" :label="__('Onboarding gate')" :description="__('Overall switch. Off means no student is redirected to the onboarding page.')" data-test="toggle-onboarding-enabled" />
            <flux:switch wire:model="onboarding_require_id_card" :label="__('Require ID card')" :description="__('The student uploads the front of their ID card.')" data-test="toggle-require-id-card" />
            <flux:switch wire:model="onboarding_check_name" :label="__('Check name on card')" :description="__('The name on the card must match the account (about 80 percent).')" data-test="toggle-check-name" />
            <flux:switch wire:model="onboarding_check_registration_no" :label="__('Check registration number on card')" :description="__('The registration number on the card must match exactly.')" data-test="toggle-check-registration-no" />
            <flux:switch wire:model="onboarding_require_photo" :label="__('Require profile photo')" data-test="toggle-require-photo" />
            <flux:switch wire:model="onboarding_require_section" :label="__('Require section')" :description="__('The student picks a section of their semester from the published timetable.')" data-test="toggle-require-section" />

            <flux:button variant="primary" class="self-end" wire:click="save">{{ __('Save') }}</flux:button>
        </div>
    </x-panel>

    <x-panel :title="__('Insights access')">
        <div class="flex flex-col gap-4 px-[22px] py-5">
            <p class="m-0 text-sm text-muted">{{ __('Turning a role off hides its Insights page, sidebar item and dashboard card at once.') }}</p>
            <flux:link :href="route('super-admin.insights.preview')" class="text-sm font-semibold" data-test="insights-preview-link">{{ __('Preview Insights') }} &rarr;</flux:link>
            <flux:switch wire:model="insights_admin_officer" :label="__('Insights for Admin Officer')" data-test="toggle-insights-admin-officer" />
            <flux:switch wire:model="insights_hod" :label="__('Insights for HOD')" data-test="toggle-insights-hod" />
            <flux:switch wire:model="insights_dean" :label="__('Insights for Dean')" data-test="toggle-insights-dean" />

            <flux:button variant="primary" class="self-end" wire:click="save">{{ __('Save') }}</flux:button>
        </div>
    </x-panel>

    <x-panel :title="__('Academic terms')">
        <div class="flex flex-col gap-4 px-[22px] py-5">
            <p class="m-0 text-sm text-muted">{{ __('Semester is worked out from their batch. Fall runs from the Fall start month until the month before Spring starts, and Spring runs from the Spring start month until the month before Fall starts.') }}</p>
            <flux:select wire:model="fall_start_month" :label="__('Fall term starts in')">
                @foreach (range(1, 12) as $month)
                    <flux:select.option :value="$month">{{ date('F', mktime(0, 0, 0, $month, 1)) }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model="spring_start_month" :label="__('Spring term starts in')">
                @foreach (range(1, 12) as $month)
                    <flux:select.option :value="$month">{{ date('F', mktime(0, 0, 0, $month, 1)) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:button variant="primary" class="self-end" wire:click="save">{{ __('Save') }}</flux:button>
        </div>
    </x-panel>

    <x-panel :title="__('Forwarding')">
        <div class="flex flex-col gap-4 px-[22px] py-5">
            <flux:input type="email" wire:model="registrar_email" :label="__('Registrar email')" :description="__('HODs and Deans forward applications to this address. Leave blank to turn off forwarding to the Registrar.')" />
            <flux:input type="text" wire:model="registrar_name" :label="__('Registrar name')" :description="__('Used in the greeting (Dear …) and in the To/CC lines. If left blank, Registrar is used.')" />

            <flux:button variant="primary" class="self-end" wire:click="save">{{ __('Save') }}</flux:button>
        </div>
    </x-panel>
</div>
