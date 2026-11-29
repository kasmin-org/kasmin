<?php

// Public forms: address and minors (V9).
return [
    'ask_address' => 'Ask for the address',
    'ask_address_hint' => 'It becomes the address of the person (a new one, or one without an address). Minors name a legal guardian in every case.',
    'address' => ['no' => 'No', 'optional' => 'Optional', 'required' => 'Required'],
    'optional' => 'optional',
    'country_hint' => 'two letters, e.g. AT – empty for this country',
    'guardian' => 'Legal guardian',
    'guardian_title' => 'Legal guardian (under :age)',
    'guardian_hint' => 'Under :age: name a legal guardian. They get an e-mail and confirm that they agree; only then are you linked with them.',
    'consent_label' => 'My legal guardian agrees to the registration and to the processing of my data.',
    'consent' => 'In the form, the minor declared that the legal guardian :name agrees to the registration and to the processing of the data.',
    'mail_subject' => ':organisation: please confirm a legal guardianship',
    'mail_text' => ':child sent the form “:form” and named you as legal guardian.',
    'mail_confirm' => 'If you are the legal guardian and agree, please confirm. You will then be linked with :child as legal guardian and can log in with this e-mail address.',
    'mail_ignore' => 'If this is not right, ignore this e-mail – nothing will be linked.',
    'page_text' => ':child named you as legal guardian. Confirm that you are the legal guardian and agree to the registration; you will then be linked with :child.',
    'accept' => 'Confirm',
    'notify_check' => ':child (form “:form”) named :guardian as legal guardian. Kasmin did not link them because :child was known already, has legal guardians already or cannot get another one – please check and link them on the page of :child if it is right.',
    'notify_limit' => ':child (form “:form”) named :guardian as legal guardian. Kasmin sent no mail: today :max such mails went to this address or came from the address of the form already – please check and link them on the page of :child if it is right.',
    'attributes' => ['guardian_first_name' => 'first name of the legal guardian', 'guardian_last_name' => 'last name of the legal guardian',
        'guardian_email' => 'e-mail address of the legal guardian', 'guardian_consent' => 'consent of the legal guardian'],
];
