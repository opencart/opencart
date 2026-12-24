<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Node\MethodCallableNode;
use PHPStan\Node\Printer\ExprPrinter;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a query with a value that is not escaped, see SafeSqlTypeExtension
 *
 * @implements Rule<Expr>
 */
class SafeSqlRule implements Rule {
	public function __construct(private ExprPrinter $printer) {}

	public function getNodeType(): string {
		return Expr::class;
	}

	public function processNode(Node $node, Scope $scope): array {
		if ($node instanceof MethodCallableNode && SafeSqlTypeExtension::isDbCall($node->getOriginalNode(), 'query', $scope)) {
			return [RuleErrorBuilder::message('The queries of this closure are not checked. Call query() instead.')->identifier('opencart.unsafeSql')->build()];
		}

		if (!$node instanceof MethodCall || !SafeSqlTypeExtension::isDbCall($node, 'query', $scope) || !$node->getArgs()) {
			return [];
		}

		$errors = [];

		foreach (SafeSqlTypeExtension::getUnsafeParts($node->getArgs()[0]->value, $scope) as $part) {
			$errors[] = RuleErrorBuilder::message('This query contains ' . $this->printer->printExpr($part) . ', which can have a value that is not escaped.')
				->identifier('opencart.unsafeSql')
				->tip('Use a cast such as (int), or put $this->db->escape() between quotes at the place where the value is added to the SQL.')
				->build();
		}

		return $errors;
	}
}
