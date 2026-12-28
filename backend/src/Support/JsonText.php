<?php

declare(strict_types=1);

namespace App\Support;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/** DQL : JSON_TEXT(i.details, 'cle') lit le texte d'une clé d'un champ JSON (opérateur ->> de PostgreSQL). */
final class JsonText extends FunctionNode
{
    private Node $field;
    private Node $key;

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->field = $parser->StringPrimary();
        $parser->match(TokenType::T_COMMA);
        $this->key = $parser->Literal();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }

    public function getSql(SqlWalker $sqlWalker): string
    {
        return \sprintf('(%s ->> %s)', $sqlWalker->walkStringPrimary($this->field), $this->key->dispatch($sqlWalker));
    }
}
