{{-- Icon-only button; :label is required and becomes the accessible name and tooltip text. --}}
@props(['icon', 'label', 'variant' => 'plain', 'size' => null, 'href' => null, 'type' => 'button'])
<x-button :variant="$variant" :size="$size" :icon="$icon" :href="$href" :type="$type" :icon-only="true" :label="$label" {{ $attributes }} />
