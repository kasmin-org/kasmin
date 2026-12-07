<?php

namespace App\Support\Automations;

/**
 * Package 18 (152B): an action whose items left out of an approval are remembered – they are not proposed again day after day
 * (Engine::preview() leaves them out). An item that reads differently – other names, another period, another last day or other
 * invoices – is another item and comes again (Engine::leftOut()).
 */
interface RemembersLeftOut {}
