<?php

// Own participant roles of an event (V4)
return [
    'roles_hint' => 'Roles with a free name, each with its kind, own price, places and age limits. The templates child, junior counsellor, team and guest fill in the fields as before.',
    'template' => 'Template', 'template_hint' => 'Fills in name, kind, who registers and "counts as sibling" like the roles of earlier versions; everything can be changed.',
    'kind' => 'Kind of role', 'kinds' => ['participant' => 'Participant', 'care' => 'Care', 'team' => 'Team'],
    'kind_hint' => 'Care and team belong to the team of the event: access to it with "own events only", flat rates, spread first in divisions. Divisions into groups take participants and care, rooms and duties only participants.',
    'name_taken' => 'Another role of this event has this name already.',
    'in_use' => 'The role ":role" has registrations and cannot be removed.',
    'all_roles' => 'All roles', 'participants' => 'All roles of the kind participant',
];
