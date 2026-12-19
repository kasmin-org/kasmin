<?php

// Der Newsletter (R26): Einstellungen, Ein- und Austragen, das Kennzeichen Newsletter an einer Aussendung.
return [
    'settings' => 'Newsletter', 'settings_intro' => 'Eingeschaltet kann sich jede Person ein- und austragen: im Profil im Portal, auf der Personenseite und mit dem Link in jedem Newsletter. Eine Aussendung mit dem Kennzeichen Newsletter geht nur an die Eingetragenen.',
    'enabled' => 'Newsletter verwenden', 'enabled_hint' => 'Aus: kein Eintragen, keine Newsletter-Aussendungen, kein Newsletter-Schalter im Portal. Wer eingetragen ist, bleibt eingetragen.',
    'form' => 'Anmeldeformular', 'form_hint' => 'Öffentliches Formular der Art „Newsletter“, über das man sich einträgt. Die Adresse wird mit dem Link in der Mail bestätigt (Double-Opt-in).',
    'ask' => 'Auf anderen öffentlichen Formularen nach dem Newsletter fragen', 'ask_hint' => 'Aus: niemand wird gefragt. Ein: auf öffentlichen Formularen, bei denen es eingeschaltet ist, auch bei der Registrierung von Erziehungsberechtigten.',
    'ask_needs_newsletter' => 'Erst „Newsletter verwenden“ einschalten.',
    'form_needed' => 'Bitte das öffentliche Formular für die Anmeldung zum Newsletter wählen.', 'form_kind' => 'Das Anmeldeformular muss von der Art „Newsletter“ sein.',
    'form_inactive' => 'Das Anmeldeformular muss aktiv sein.', 'form_in_use' => 'Dieses Formular ist die Anmeldung zum Newsletter. Bitte zuerst den Newsletter ausschalten oder ein anderes Formular verknüpfen.',
    'off' => 'Der Newsletter ist in den Einstellungen ausgeschaltet.',
    'no_email' => 'Diese Person hat keine E-Mail-Adresse für den Newsletter.',
    'subscribers' => '{0} Niemand ist eingetragen.|{1} Eine Person ist eingetragen.|[2,*] :count Personen sind eingetragen.',
    'subscribe' => 'Für den Newsletter eintragen', 'unsubscribe' => 'Vom Newsletter abmelden', 'subscribe_again' => 'Wieder für den Newsletter eintragen',
    'admin_subscribe_hint' => 'Nur mit Einwilligung der Person, z. B. auf Papier oder am Telefon. Gespeichert wird sie mit der Quelle „Verwaltung“.',
    'subscribed' => 'Sie sind für den Newsletter eingetragen.', 'unsubscribed' => 'Sie sind vom Newsletter abgemeldet und bekommen ihn nicht mehr.',
    'admin_subscribed' => ':name ist für den Newsletter eingetragen.', 'admin_unsubscribed' => ':name ist vom Newsletter abgemeldet.',
    'mailing' => 'Newsletter', 'mailing_hint' => 'Nur an die für den Newsletter Eingetragenen, jeweils an die Person selbst, mit einem Link zum Abmelden. Ohne Gruppen, Veranstaltung oder Personen: an alle Eingetragenen.',
    'footer' => 'Sie bekommen diesen Newsletter, weil Sie sich dafür eingetragen haben.', 'footer_link' => 'Abmelden',
    'page_title' => 'Newsletter', 'page_subscribed' => ':name, Sie sind für unseren Newsletter eingetragen.', 'page_not_subscribed' => ':name, Sie sind nicht für unseren Newsletter eingetragen.',
    'page_note' => 'Mails zu Ihren eigenen Anmeldungen und Rechnungen bekommen Sie immer.',
    'portal_title' => 'Newsletter', 'portal_on' => 'Sie bekommen den Newsletter.', 'portal_off' => 'Sie bekommen den Newsletter nicht.',
    'states' => ['subscribed' => 'eingetragen', 'not' => 'nicht eingetragen', 'only' => 'Nur Newsletter'],
    'only_shown' => '{1} Eine Person bekommt nur den Newsletter.|[2,*] :count Personen bekommen nur den Newsletter.',
    'only_hidden' => '{1} Eine Person bekommt nur den Newsletter und ist hier ausgeblendet.|[2,*] :count Personen bekommen nur den Newsletter und sind hier ausgeblendet.', 'show_only' => 'Anzeigen', 'hide_only' => 'Ausblenden',
];
