<?php

namespace App\Support\Api\Fields;

use Attribute;

/** On a controller method: its JSON request body is the field set of this class, for creating or for changing. */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class ApiFields
{
    /** @param  class-string<ApiFieldSet>  $fields */
    public function __construct(public string $fields, public bool $create) {}
}
