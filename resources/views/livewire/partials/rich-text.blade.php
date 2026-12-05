{{-- The rich text box (public/js/rich-text.js) for the Share form and the translation form (App\Livewire\MemberPosts),
    bound to $body; photos go through storeTextPhoto. $label, $placeholder, $tall, and $key (a new key starts a new
    editor). wire:ignore keeps the editor when Livewire updates the form. --}}
<div class="field">
    <span>{{ $label }}</span>
    <div class="rte {{ $tall ? 'tall' : '' }}" wire:ignore wire:key="{{ $key }}"
         x-data="richText($wire, 'body', 'textPhoto', 'storeTextPhoto')"
         data-label="{{ $label }}"
         data-link-prompt="{{ __('site.contribute.link_prompt') }}"
         data-video-prompt="{{ __('site.contribute.video_prompt') }}" data-video-invalid="{{ __('site.contribute.video_invalid') }}"
         data-video-limit="{{ __('site.contribute.video_limit', ['max' => \App\Livewire\MemberPosts::MAX_TEXT_VIDEOS]) }}" data-video-max="{{ \App\Livewire\MemberPosts::MAX_TEXT_VIDEOS }}"
         data-photo-prefix="{{ $photoPrefix }}">
        <div class="rte-toolbar" role="toolbar" aria-label="{{ __('site.contribute.formatting') }}">
            @foreach ([
                'bold' => '<b>B</b>',
                'italic' => '<i style="font-family:Georgia,serif">I</i>',
                'heading' => '<b>H</b>',
                'subheading' => '<b style="font-size:12px">H</b>',
                'bulletList' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="7" r="1.6"/><circle cx="5" cy="12" r="1.6"/><circle cx="5" cy="17" r="1.6"/><path d="M9.5 7h10M9.5 12h10M9.5 17h10" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>',
                'orderedList' => '<svg viewBox="0 0 24 24" aria-hidden="true"><text x="2.5" y="9" font-size="7" font-weight="700">1</text><text x="2.5" y="19" font-size="7" font-weight="700">2</text><path d="M9.5 7h10M9.5 17h10" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>',
                'blockquote' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 17c0-4 1-7 5-9l1 1.5c-2 1.2-2.7 2.6-2.8 4.5H11v5H5Zm8 0c0-4 1-7 5-9l1 1.5c-2 1.2-2.7 2.6-2.8 4.5H19v5h-6Z"/></svg>',
            ] as $command => $icon)
                <button type="button" class="rte-btn" @mousedown.prevent @click="toggle('{{ $command }}')" :aria-pressed="active.{{ $command }} ? 'true' : 'false'" :disabled="!ready"
                        title="{{ __('site.contribute.format_'.$command) }}" aria-label="{{ __('site.contribute.format_'.$command) }}">{!! $icon !!}</button>
            @endforeach
            <button type="button" class="rte-btn" @mousedown.prevent @click="link()" :aria-pressed="active.link ? 'true' : 'false'" :disabled="!ready"
                    title="{{ __('site.contribute.format_link') }}" aria-label="{{ __('site.contribute.format_link') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1.2 1.2M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1.2-1.2" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg></button>
            <button type="button" class="rte-btn rte-photo-btn" @mousedown.prevent @click="pickPhotos()" :disabled="!ready"
                    title="{{ __('site.contribute.format_image') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5h1.7l1.2-1.6h5.2L15.8 5h1.7A2.5 2.5 0 0 1 20 7.5v9a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 16.5v-9Z" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linejoin="round"/><circle cx="12" cy="12" r="3.3" stroke="currentColor" stroke-width="1.8" fill="none"/></svg><span>{{ __('site.contribute.format_image') }}</span></button>
            <input class="sr" type="file" x-ref="photoInput" accept="image/jpeg,image/png,image/webp" multiple tabindex="-1" aria-hidden="true" @change="addPhotos([...$event.target.files])">
            {{-- A YouTube or Facebook video between paragraphs (shown once the editor can hold them). --}}
            <button type="button" class="rte-btn rte-photo-btn" @mousedown.prevent @click="addVideo()" :disabled="!ready" x-show="videos" x-cloak
                    title="{{ __('site.contribute.format_video') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="6" width="17" height="12" rx="3" stroke="currentColor" stroke-width="1.8" fill="none"/><path d="M10.5 9.5v5l4.5-2.5z" fill="currentColor"/></svg><span>{{ __('site.contribute.format_video') }}</span></button>
        </div>
        <div class="rte-body">
            {{-- Example text while the editor is empty (the editor has no placeholder of its own). --}}
            <p class="rte-placeholder" x-show="empty" aria-hidden="true">{{ $placeholder }}</p>
            <div x-ref="area"></div>
            {{-- Shown next to a photo when it is tapped (TipTap bubble menu). --}}
            <div x-ref="photoMenu" class="rte-photomenu" role="toolbar" aria-label="{{ __('site.contribute.photo_menu') }}" style="visibility:hidden">
                <div class="rte-group">
                    @foreach (['small' => "'small'", 'medium' => "'medium'", 'full' => 'null'] as $size => $value)
                        <button type="button" class="rte-chip" @mousedown.prevent @click="setPhoto({ size: {{ $value }} })" :aria-pressed="photo.size === {{ $value }} ? 'true' : 'false'">{{ __('site.contribute.photo_'.$size) }}</button>
                    @endforeach
                </div>
                <div class="rte-group">
                    @foreach ([
                        'left' => ["'left'", '<path d="M4 5h7v7H4zM14 6h6M14 10h6M4 15h16M4 19h16"/>'],
                        'center' => ['null', '<path d="M8 4h8v8H8zM4 16h16M4 20h16"/>'],
                        'right' => ["'right'", '<path d="M13 5h7v7h-7zM4 6h6M4 10h6M4 15h16M4 19h16"/>'],
                    ] as $align => [$value, $path])
                        <button type="button" class="rte-btn" @mousedown.prevent @click="setPhoto({ align: {{ $value }} })" :aria-pressed="photo.align === {{ $value }} ? 'true' : 'false'"
                                title="{{ __('site.contribute.photo_'.$align) }}" aria-label="{{ __('site.contribute.photo_'.$align) }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round">{!! $path !!}</svg></button>
                    @endforeach
                </div>
                <div class="rte-group">
                    <button type="button" class="rte-btn" @mousedown.prevent @click="movePhoto(-1)" title="{{ __('site.contribute.photo_up') }}" aria-label="{{ __('site.contribute.photo_up') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M6 11l6-6 6 6"/></svg></button>
                    <button type="button" class="rte-btn" @mousedown.prevent @click="movePhoto(1)" title="{{ __('site.contribute.photo_down') }}" aria-label="{{ __('site.contribute.photo_down') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M6 13l6 6 6-6"/></svg></button>
                    <button type="button" class="rte-btn danger" @mousedown.prevent @click="removePhoto()" title="{{ __('site.contribute.photo_remove') }}" aria-label="{{ __('site.contribute.photo_remove') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/></svg></button>
                </div>
            </div>
            {{-- Shown next to a video when it is tapped: move it up or down, or remove it. --}}
            <div x-ref="videoMenu" class="rte-photomenu" role="toolbar" aria-label="{{ __('site.contribute.video_menu') }}" style="visibility:hidden">
                <div class="rte-group">
                    <button type="button" class="rte-btn" @mousedown.prevent @click="moveVideo(-1)" title="{{ __('site.contribute.photo_up') }}" aria-label="{{ __('site.contribute.photo_up') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M6 11l6-6 6 6"/></svg></button>
                    <button type="button" class="rte-btn" @mousedown.prevent @click="moveVideo(1)" title="{{ __('site.contribute.photo_down') }}" aria-label="{{ __('site.contribute.photo_down') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M6 13l6 6 6-6"/></svg></button>
                    <button type="button" class="rte-btn danger" @mousedown.prevent @click="removeVideo()" title="{{ __('site.contribute.video_remove') }}" aria-label="{{ __('site.contribute.video_remove') }}"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/></svg></button>
                </div>
            </div>
        </div>
        <p class="rte-status" x-show="uploading > 0" x-cloak role="status">{{ __('site.contribute.photo_uploading') }}</p>
        <p class="rte-status error" x-show="failed && uploading === 0" x-cloak role="alert">{{ __('site.contribute.photo_failed') }}</p>
    </div>
    <p class="muted small" style="font-weight:500">{{ __('site.contribute.format_help') }}</p>
</div>
@error('body') <p class="error small">{{ $message }}</p> @enderror
@error('textPhoto') <p class="error small">{{ $message }}</p> @enderror
