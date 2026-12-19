<?php

// N11 (47): die Möglichkeiten einer Auswahl, bei Formularen und Stammdatenfeldern gleich.
return [
    'choices' => 'Möglichkeiten',
    'choices_hint' => 'Was zur Auswahl steht, z. B. „Keine“ und „Ja, und zwar:“. Mit Textfeld: fragt dazu nach einem Text. Nichts zu melden: beantwortet, aber in Listen mit „Nur Personen mit Angabe“ nicht angeführt.',
    'label' => 'Bezeichnung', 'with_text' => 'Mit Textfeld', 'means_none' => 'Nichts zu melden',
    'multiple' => 'Mehrere möglich', 'multiple_hint' => 'Zum Ankreuzen statt nur eine, z. B. „Küche“ und „Zelte“.',
    'add' => 'Möglichkeit hinzufügen', 'add_yes_no' => 'Ja/Nein einfügen', 'add_insurances' => 'Krankenversicherungen einfügen',
    'retired' => 'nicht mehr angeboten', 'retired_label' => ':choice (nicht mehr angeboten)', 'offer_again' => 'Wieder anbieten',
    'gone' => 'Möglichkeit, die es nicht mehr gibt',
    'unknown' => 'Unbekannt', 'no_answer' => 'Keine Angabe', 'text_for' => 'Text zu „:choice“',
    'errors' => [
        'unknown' => 'Bitte wählen Sie eine der Möglichkeiten: :choices.',
        'only_one' => 'Bitte wählen Sie nur eine Möglichkeit.',
        'retired' => '„:choice“ wird nicht mehr angeboten. Bitte wählen Sie eine andere Möglichkeit.',
        'deleted' => 'Diese Möglichkeit gibt es nicht mehr. Bitte wählen Sie eine andere.',
        'text_missing' => 'Bitte ergänzen Sie den Text zu „:choice“.',
        'text_alone' => 'Sie haben einen Text eingetragen, aber die Möglichkeit dazu nicht gewählt. Bitte wählen Sie sie aus oder leeren Sie den Text.',
        'no_text' => '„:choice“ hat kein Textfeld.',
        'text_long' => 'Der Text darf höchstens :max Zeichen lang sein.',
        'shape' => 'Eine Auswahl ist die ID oder die genaue Bezeichnung einer Möglichkeit, mit Text als {"option": …, "text": …}.',
        'needed' => 'Eine Auswahl braucht mindestens eine Möglichkeit.',
        'label' => 'Jede Möglichkeit braucht eine Bezeichnung mit höchstens :max Zeichen.',
        'entry' => 'Eine Möglichkeit ist ein Text oder {id, label, with_text, means_none, active}.',
        'double' => 'Jede Bezeichnung darf nur einmal vorkommen; doppelt: :labels.',
        'taken' => '„:label“ gibt es schon unter den nicht mehr angebotenen Möglichkeiten. Bitte bieten Sie diese wieder an oder nehmen Sie eine andere Bezeichnung.',
        'foreign' => 'Diese ID gehört zu keiner Möglichkeit dieses Felds. Für eine andere Installation lassen Sie die IDs weg.',
        'too_many' => 'Höchstens :max Möglichkeiten je Feld.',
        'changed_meanwhile' => 'Die Möglichkeiten wurden inzwischen woanders geändert. Es wurde nichts gespeichert: Bitte schließen Sie das Fenster, öffnen Sie das Feld neu und ändern Sie es noch einmal.',
    ],
];
