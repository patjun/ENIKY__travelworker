{{-- Research prompt with copy button. Filament's button brings its own styles; the prompt box uses inline styles so it does not depend on classes in the theme build. --}}
<div x-data="{ copied: false }" class="space-y-2">
    <x-filament::button
        type="button"
        size="sm"
        icon="heroicon-o-clipboard-document"
        x-on:click="navigator.clipboard.writeText($refs.prompt.innerText); copied = true; setTimeout(() => copied = false, 2000)"
    >
        <span x-text="copied ? 'Kopiert' : 'Kopieren'">Kopieren</span>
    </x-filament::button>

    <pre
        x-ref="prompt"
        class="overflow-auto rounded-lg bg-gray-50 p-4 text-xs dark:bg-gray-900"
        style="max-height: 60vh; white-space: pre-wrap;"
    >{{ $prompt }}</pre>
</div>
