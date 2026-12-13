{{--
    The required consent to the privacy policy of a public form and of the sign-up (G2: its own message at the tick). G38: the
    words "privacy policy" link the policy of the organisation (Administration → Organisation, opens in a new tab, so nothing
    typed is lost); without an address the text stays without a link and the system status warns.
--}}
@php($linked = \App\Support\Events\PublicForms::privacyConsentHtml())
@include('public.checkbox', ['name' => 'privacy', 'html' => $linked !== null, 'text' => $linked ?? __('portal.privacy_consent'), 'required' => __('public.privacy_required')])
