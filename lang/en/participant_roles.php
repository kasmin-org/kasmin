<?php

// Own participant roles of an event (V4)
return [
    'roles_hint' => 'Who can take part: per role a free name, a price, places and age limits of its own. Without a role nobody registers, e.g. for a general assembly.',
    'template' => 'Template', 'template_hint' => 'Fills in name, kind and who registers of a usual role; everything can be changed.',
    'kind' => 'Kind of role', 'kinds' => ['participant' => 'Participant', 'team' => 'Team'],
    'kind_hint' => 'Team: belongs to the team of the event, e.g. leaders, kitchen or stage crew. Who is in the team may open the event with a role for "own events only" and is spread first in divisions.',
    'name_taken' => 'Another role of this event has this name already.',
    'participants' => 'All roles of the kind participant',
];
