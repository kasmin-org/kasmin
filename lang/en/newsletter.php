<?php

// The newsletter (R26): settings, subscribing and unsubscribing, the newsletter mark of a mailing.
return [
    'settings' => 'Newsletter', 'settings_intro' => 'Switched on, every person can subscribe and unsubscribe: in the portal profile, on the person page and with the link in every newsletter. A mailing marked as newsletter goes only to the people subscribed.',
    'enabled' => 'Use the newsletter', 'enabled_hint' => 'Off: no subscribing, no newsletter mailings, no newsletter switch in the portal. People who subscribed stay subscribed.',
    'form' => 'Sign-up form', 'form_hint' => 'Public form of the kind "Newsletter" where people subscribe. They confirm their address with the link in the mail (double opt-in).',
    'ask' => 'Ask for the newsletter on other public forms', 'ask_hint' => 'Off: nobody is asked. On: on public forms where it is switched on, also at the sign-up of legal guardians.',
    'ask_needs_newsletter' => 'Switch on "Use the newsletter" first.',
    'form_needed' => 'Please choose the public form for the sign-up to the newsletter.', 'form_kind' => 'The sign-up form must be of the kind "Newsletter".',
    'form_inactive' => 'The sign-up form must be active.', 'form_in_use' => 'This form is the sign-up of the newsletter. Switch the newsletter off or link another form first.',
    'off' => 'The newsletter is switched off in the settings.',
    'no_email' => 'This person has no e-mail address for the newsletter.',
    'subscribers' => '{0} Nobody is subscribed.|{1} One person is subscribed.|[2,*] :count people are subscribed.',
    'subscribe' => 'Subscribe to the newsletter', 'unsubscribe' => 'Unsubscribe from the newsletter', 'subscribe_again' => 'Subscribe to the newsletter again',
    'admin_subscribe_hint' => 'Only with the consent of the person, e.g. given on paper or by phone. It is saved with the source "admin interface".',
    'subscribed' => 'You are subscribed to the newsletter.', 'unsubscribed' => 'You are unsubscribed from the newsletter. You will not get it any more.',
    'admin_subscribed' => ':name is subscribed to the newsletter.', 'admin_unsubscribed' => ':name is unsubscribed from the newsletter.',
    'mailing' => 'Newsletter', 'mailing_hint' => 'Only to the people subscribed to the newsletter, each to themselves, with a link to unsubscribe. Without groups, event or people: to everybody subscribed.',
    'footer' => 'You get this newsletter because you subscribed to it.', 'footer_link' => 'Unsubscribe',
    'page_title' => 'Newsletter', 'page_subscribed' => ':name, you are subscribed to our newsletter.', 'page_not_subscribed' => ':name, you are not subscribed to our newsletter.',
    'page_note' => 'Mails about your own registrations and invoices are always sent.',
    'portal_title' => 'Newsletter', 'portal_on' => 'You get the newsletter.', 'portal_off' => 'You do not get the newsletter.',
    'states' => ['subscribed' => 'subscribed', 'not' => 'not subscribed', 'only' => 'Newsletter only'],
    'only_shown' => '{1} One person only gets the newsletter.|[2,*] :count people only get the newsletter.',
    'only_hidden' => '{1} One person only gets the newsletter and is not shown here.|[2,*] :count people only get the newsletter and are not shown here.', 'show_only' => 'Show', 'hide_only' => 'Hide',
];
