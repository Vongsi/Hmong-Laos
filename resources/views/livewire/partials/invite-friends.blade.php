{{-- Invite friends (App\Support\Invites): the member's own link to the Join page, to share; friends who join with it
     are counted, and their account says who invited them. wire:ignore: the Share button that public/js/site.js shows
     on phones that have a share menu stays shown when Livewire redraws My account. --}}
@php($message = __('site.invite.message', ['brand' => __('site.brand')]))
<div id="invite" class="join-card invite-card" wire:ignore>
    <div>
        <h2 class="h-sm" style="margin:0">{{ __('site.invite.title') }}</h2>
        <p class="muted small" style="margin:4px 0 0">{{ __('site.invite.help') }}</p>
    </div>
    <label class="field">{{ __('site.invite.your_link') }}
        <input type="text" value="{{ $inviteLink }}" readonly onfocus="this.select()">
    </label>
    <div class="share">
        <button class="share-btn" type="button" data-native-share data-text="{{ $message }}" data-url="{{ $inviteLink }}" hidden>{{ __('site.invite.share') }}</button>
        <a class="share-btn wa" href="https://wa.me/?text={{ rawurlencode($message.' '.$inviteLink) }}" target="_blank" rel="noopener">WhatsApp</a>
        <a class="share-btn fb" href="https://www.facebook.com/sharer/sharer.php?u={{ rawurlencode($inviteLink) }}" target="_blank" rel="noopener">Facebook</a>
        <button class="share-btn" type="button" data-copy="{{ $inviteLink }}" data-done="{{ __('site.share.copied') }}">{{ __('site.share.copy') }}</button>
    </div>
    <p class="small" style="margin:0"><b>{{ trans_choice('site.invite.joined', $invitedCount, ['count' => $invitedCount]) }}</b></p>
</div>
