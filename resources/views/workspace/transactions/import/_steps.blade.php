{{-- The four import steps (NEW-002). $step: 1 upload, 2 columns, 3 review. --}}
<ol class="pmm-import-steps mb-3" aria-label="Import steps">
    @foreach (['Upload the file', 'Choose the columns', 'Review and tick rows', 'Saved'] as $n => $label)
        <li @class(['is-current' => $step === $n + 1, 'is-done' => $step > $n + 1]) @if ($step === $n + 1) aria-current="step" @endif>{{ $label }}</li>
    @endforeach
</ol>
