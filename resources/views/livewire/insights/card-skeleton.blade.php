<x-panel :title="__('Insights this semester')" data-test="insights-card-skeleton">
    <div class="grid animate-pulse grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3" aria-busy="true">
        @foreach (range(1, 3) as $i)
            <div class="flex flex-col gap-2">
                <span class="h-4 w-28 rounded bg-[#EFEAED]"></span>
                <span class="h-7 w-16 rounded bg-[#EFEAED]"></span>
            </div>
        @endforeach
    </div>
</x-panel>
