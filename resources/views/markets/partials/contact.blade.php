{{-- Call / WhatsApp the shop. Params: $contact, $label --}}
<div class="mk-contact">
    @if ($contact->whatsapp)
        <a href="{{ $contact->whatsapp }}" target="_blank" rel="noopener" class="mk-btn is-wa"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> {{ $label ?? 'WhatsApp' }}</a>
    @endif
    @if ($contact->tel)
        <a href="{{ $contact->tel }}" class="mk-btn is-soft"><i class="fa-solid fa-phone" aria-hidden="true"></i> Call</a>
    @endif
    @unless ($contact->tel)
        <span class="mk-muted">This shop hasn't added a phone number yet.</span>
    @endunless
    <button type="button" class="mk-btn is-soft" data-mk-share="{{ url()->current() }}"><i class="fa-solid fa-share-nodes" aria-hidden="true"></i> Share</button>
</div>
