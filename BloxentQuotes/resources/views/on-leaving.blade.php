<div class="bx bx-stack">
    @include('bxquotes::kit')
    <p>{{ __($contract->leave_at ? 'bxquotes::t.leaves_about' : 'bxquotes::t.leave_about', ['day' => $day->isoFormat('LL')]) }}</p>
    <div class="bx-fit"><a href="{{ route('bxquotes.contract', $contract->service_id) }}"><x-button.primary type="button" tabindex="-1">{{ __('bxquotes::t.to_contract') }}</x-button.primary></a></div>
</div>
