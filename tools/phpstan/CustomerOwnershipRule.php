<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a query of a storefront account model on orders, subscriptions or returns that does not check the owner
 *
 * The methods of these models are given IDs that come from the request. The query has to be restricted to the logged in
 * customer itself, with `customer_id` = $this->customer->getId(), and not depend on what the caller has checked before.
 *
 * @implements Rule<Stmt\ClassMethod>
 */
class CustomerOwnershipRule implements Rule {
	private const TABLES = '/^(order|order_history|order_option|order_product|order_subscription|order_total|return|return_history|subscription|subscription_history|subscription_option|subscription_product)`/';

	/**
	 * @var array<string, array<Expr>> the values that the current method gives to each variable
	 */
	private array $values = [];

	public function getNodeType(): string {
		return Stmt\ClassMethod::class;
	}

	public function processNode(Node $node, Scope $scope): array {
		if (!preg_match('/^Opencart\\\\Catalog\\\\Model\\\\Account(\\\\|$)/', (string)$scope->getNamespace())) {
			return [];
		}

		$finder = new NodeFinder();

		$this->values = [];

		foreach ($finder->find($node, static fn (Node $child): bool => $child instanceof Expr\Assign || $child instanceof Expr\AssignOp\Concat) as $assign) {
			if (($assign instanceof Expr\Assign || $assign instanceof Expr\AssignOp\Concat) && $assign->var instanceof Expr\Variable && is_string($assign->var->name)) {
				$this->values[$assign->var->name][] = $assign->expr;
			}
		}

		$errors = [];

		foreach ($finder->findInstanceOf($node, Expr\MethodCall::class) as $call) {
			if (!$this->isThisProperty($call->var, 'db') || !$call->name instanceof Identifier || $call->name->toLowerString() !== 'query' || !$call->getArgs()) {
				continue;
			}

			$parts = $this->getParts($call->getArgs()[0]->value, []);

			$table = $this->getTable($parts);

			// An INSERT creates a row, it can't reach the row of somebody else
			if (!$table || ($parts[0] instanceof String_ && preg_match('/^\s*INSERT\s/i', $parts[0]->value)) || $this->hasOwner($parts)) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message('The model method ' . $node->name->name . '() queries the table "' . $table . '" without checking that it belongs to the customer.')
				->identifier('opencart.customerOwnership')
				->line($call->getStartLine())
				->tip('Add `customer_id` = \'" . (int)$this->customer->getId() . "\' to the query, with a JOIN if the table has no customer_id.')
				->build();
		}

		return $errors;
	}

	/**
	 * Get the parts of a query in the order in which they are put together
	 *
	 * @param array<string, true> $seen the variables that lead to this expression
	 *
	 * @return array<Expr>
	 */
	private function getParts(Expr $expr, array $seen): array {
		if ($expr instanceof Expr\BinaryOp\Concat) {
			return array_merge($this->getParts($expr->left, $seen), $this->getParts($expr->right, $seen));
		}

		if ($expr instanceof Expr\Variable && is_string($expr->name) && !isset($seen[$expr->name]) && isset($this->values[$expr->name])) {
			$seen[$expr->name] = true;

			$parts = [];

			foreach ($this->values[$expr->name] as $value) {
				$parts = array_merge($parts, $this->getParts($value, $seen));
			}

			return $parts;
		}

		return [$expr];
	}

	/**
	 * Get the first table of a query that holds the records of a customer
	 *
	 * @param array<Expr> $parts
	 */
	private function getTable(array $parts): string {
		foreach ($parts as $i => $part) {
			$next = $parts[$i + 1] ?? null;

			if ($part instanceof Expr\ConstFetch && $part->name->toString() === 'DB_PREFIX' && $next instanceof String_ && preg_match(self::TABLES, $next->value, $match)) {
				return $match[1];
			}
		}

		return '';
	}

	/**
	 * Check if a query compares customer_id with the ID of the logged in customer
	 *
	 * @param array<Expr> $parts
	 */
	private function hasOwner(array $parts): bool {
		foreach ($parts as $i => $part) {
			if (!$part instanceof String_ || !preg_match('/`customer_id`\s*=\s*\'$/', $part->value)) {
				continue;
			}

			$id = $parts[$i + 1] ?? null;

			while ($id instanceof Expr\Cast) {
				$id = $id->expr;
			}

			if ($id instanceof Expr\MethodCall && $id->name instanceof Identifier && $id->name->toLowerString() === 'getid' && $this->isThisProperty($id->var, 'customer')) {
				return true;
			}
		}

		return false;
	}

	private function isThisProperty(Expr $expr, string $name): bool {
		return $expr instanceof Expr\PropertyFetch && $expr->var instanceof Expr\Variable && $expr->var->name === 'this' && $expr->name instanceof Identifier && $expr->name->name === $name;
	}
}
