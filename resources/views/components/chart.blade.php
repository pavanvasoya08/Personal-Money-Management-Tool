{{--
    Chart container (Chart.js 4, loaded only on pages with a chart). :config is a Chart.js config array
    (type, data) prepared by the server; colours come from the design tokens. :label describes the chart for
    screen readers; provide the figures in a table too where they matter.
--}}
@props(['id', 'config', 'label', 'height' => 280, 'format' => 'money'])
<div {{ $attributes->class('pmm-chart') }} data-chart data-chart-format="{{ $format }}" style="height: {{ (int) $height }}px">
    <canvas id="{{ $id }}" role="img" aria-label="{{ $label }}"></canvas>
    <script type="application/json">@json($config)</script>
</div>
