<?php

namespace App\Support\Mail\Twig;

use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\Binary\ConcatBinary;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\Unary\SpreadUnary;
use Twig\Node\ForNode;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\Node\PrintNode;
use Twig\NodeVisitor\NodeVisitorInterface;

/**
 * Puts the checks of TwigLimits into a compiled template: around every "~", filter and printed value, and at the start of
 * the body of every loop. Runs after the escaper and the sandbox (priority 0), so it sees their nodes and they see the
 * template as written.
 */
final class LimitsNodeVisitor implements NodeVisitorInterface
{
    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if ($node instanceof SpreadUnary) {
            throw new SyntaxError(TwigLimits::SPREAD, $node->getTemplateLine(), $node->getSourceContext());
        }
        if ($node instanceof ForNode) {
            $node->setNode('body', new Nodes([new LoopTickNode($node->getTemplateLine()), $node->getNode('body')]));

            return $node;
        }
        if ($node instanceof PrintNode) {
            $expr = $node->getNode('expr');
            if ($expr instanceof AbstractExpression && ! $expr instanceof CheckedValue) {
                $node->setNode('expr', new CheckedValue($expr));
            }

            return $node;
        }

        return $node instanceof ConcatBinary || $node instanceof FilterExpression ? new CheckedValue($node) : $node;
    }

    public function getPriority(): int
    {
        return 10;
    }
}
