<?php

namespace App\Support\Documents;

use RuntimeException;

/** A template cannot be rendered (a placeholder that does not exist, a tag that is not closed). */
class DocumentException extends RuntimeException {}
