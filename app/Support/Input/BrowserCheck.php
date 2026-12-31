<?php

namespace App\Support\Input;

/**
 * A rule the browser can check as well: the message then stands at the field as soon as it is left, without a request. The check itself is in
 * resources/js/field-rules.js under the same name; both are tested with tests/Fixtures/field-checks.json. The server always checks again.
 */
interface BrowserCheck
{
    /** @return array{0: string, 1: mixed, 2: string} name of the check, what it needs to know, and what is said when it fails */
    public function browserCheck(): array;
}
