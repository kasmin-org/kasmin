<?php

namespace App\Support\Import;

use App\Models\ImportBatch;
use RuntimeException;

/**
 * A second import of people while one is running (0.48, review 0.45 / 14B): one import at a time, so that two imports do
 * not change the same people block by block in turns. The REST API answers 409 with this message, MCP passes it on.
 */
final class ImportRunning extends RuntimeException
{
    public function __construct(public readonly ImportBatch $batch)
    {
        $progress = PeopleImporter::progress($batch);
        parent::__construct(sprintf('An import of people is already running (import %d, block %d of %d, %d of %d rows). Start the next one when it is done.',
            $batch->id, $progress['block'], $progress['blocks'], $progress['done'], $progress['rows']));
    }
}
