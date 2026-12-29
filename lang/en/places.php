<?php

return [
    'use' => 'Suggest postcode and town',
    'use_hint' => 'While an address is typed, Kasmin fills in the town for the postcode and the other way round – in Austria, Germany, Switzerland and Liechtenstein. The lists are on your server; no address goes to anybody.',
    'install_hint' => 'Wherever an address is typed, Kasmin then fills in the town for the postcode and the other way round. No address goes to anybody.',
    'list' => 'Postcodes and towns',
    'count' => 'Suggestions: :count. Choose with the arrow keys.',
    'filled' => 'Town filled in: :city',
    'status' => [
        'label' => 'List of postcodes',
        'country' => ':country: as of :date (:source).',
        'shipped' => ':country: as of :date, comes with updates of Kasmin (:source).',
        'failed' => 'The last renewal on :time failed (:source): :error. The data there are stay in use.',
    ],
];
