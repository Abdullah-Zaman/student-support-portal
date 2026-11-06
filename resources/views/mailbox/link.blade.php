<x-layouts::app :title="__('Check this link')">
    <div class="mx-auto flex max-w-xl flex-col gap-5 py-10">
        <x-page-header :title="__('Before you leave the portal')" :subtitle="__('This link came from an email. Check where it goes first.')" />

        <x-card>
            <dl class="flex flex-col gap-4 text-sm">
                <div>
                    <dt class="text-subtle">{{ $link['scheme'] === 'mailto' ? __('Email domain') : __('Website') }}</dt>
                    <dd class="mt-1 break-all text-lg font-semibold text-ink">{{ $link['display_host'] !== '' ? $link['display_host'] : __('Unknown') }}</dd>
                </div>

                @if ($link['is_idn'])
                    <div role="alert" class="rounded-lg bg-amber-50 p-3 text-amber-900">
                        {{ __('This address uses special characters and may imitate another site. Its real form is:') }}
                        <span class="break-all font-semibold">{{ $link['punycode_host'] }}</span>
                    </div>
                @endif

                @if ($link['is_ip'] || $link['has_credentials'])
                    <div role="alert" class="rounded-lg bg-amber-50 p-3 text-amber-900">
                        {{ __('This link uses an IP address or embedded login details, which is unusual for a genuine site.') }}
                    </div>
                @endif

                <div>
                    <dt class="text-subtle">{{ __('Full address') }}</dt>
                    <dd class="mt-1 break-all text-ink-soft">{{ $link['url'] }}</dd>
                </div>
            </dl>

            <div class="mt-6 flex flex-wrap gap-3">
                <a href="{{ $link['url'] }}" rel="noopener noreferrer nofollow" class="rounded-lg bg-plum px-4 py-2 text-sm font-semibold text-white">
                    {{ $link['scheme'] === 'mailto' ? __('Write an email') : __('Open the website') }}
                </a>
            </div>
        </x-card>
    </div>
</x-layouts::app>
