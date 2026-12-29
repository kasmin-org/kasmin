<?php

namespace App\Support\Mail\Twig;

use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

/** Counts a pass of a loop (TwigLimits::tick(), see LimitsNodeVisitor). */
#[YieldReady]
final class LoopTickNode extends Node
{
    public function __construct(int $lineno)
    {
        parent::__construct([], [], $lineno);
    }

    public function compile(Compiler $compiler): void
    {
        $compiler->write('\\'.TwigLimits::class."::tick();\n");
    }
}
