<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports a public method of an admin controller that changes data for a user without the modify permission
 *
 * Every public method of a controller is a page that can be opened with its route. A change must not be reached if
 * $this->user->hasPermission('modify', ...) is false: the check has to return, or set an error that the change depends on.
 *
 * @implements Rule<Stmt\Class_>
 */
class ModifyPermissionRule implements Rule {
	// Functions that change files
	private const FUNCTIONS = ['copy', 'file_put_contents', 'fwrite', 'mkdir', 'move_uploaded_file', 'oc_directory_delete', 'rename', 'rmdir', 'unlink'];

	/**
	 * @var array<string, Stmt\ClassMethod>
	 */
	private array $methods = [];

	/**
	 * @var array<string, array<Expr>> the values that the current method gives to each variable
	 */
	private array $queries = [];

	public function getNodeType(): string {
		return Stmt\Class_::class;
	}

	public function processNode(Node $node, Scope $scope): array {
		if (!preg_match('/^Opencart\\\\Admin\\\\(Controller|Model)(\\\\|$)/', (string)$scope->getNamespace(), $match)) {
			return [];
		}

		$this->methods = [];

		foreach ($node->getMethods() as $method) {
			$this->methods[$method->name->toLowerString()] = $method;
		}


		$errors = [];

		foreach ($node->getMethods() as $method) {
			if ($match[1] === 'Model') {
				if (str_starts_with($method->name->name, 'get')) {
					foreach ($this->getChanges($method, []) as [$change, $line]) {
						$errors[] = RuleErrorBuilder::message('The model method ' . $method->name->name . '() calls ' . $change . ', but its name says that it only reads.')
							->identifier('opencart.modifyPermission')
							->line($line)
							->build();
					}
				}

				continue;
			}

			// The framework does not call a method that starts with two underscores
			if (!$method->isPublic() || str_starts_with($method->name->name, '__')) {
				continue;
			}

			foreach ($this->getChanges($method, []) as [$change, $line]) {
				$errors[] = RuleErrorBuilder::message('The page ' . $method->name->name . '() calls ' . $change . ' for a user without the modify permission.')
					->identifier('opencart.modifyPermission')
					->line($line)
					->tip('Check $this->user->hasPermission(\'modify\', ...) first, and only make the change if there is no error.')
					->build();
			}
		}

		return $errors;
	}

	/**
	 * Get the changes that a method makes without the permission
	 *
	 * @param array<string, true> $parents the methods that lead to this one
	 *
	 * @return array<array{string, int}>
	 */
	private function getChanges(Stmt\ClassMethod $method, array $parents): array {
		$parents[$method->name->toLowerString()] = true;

		$errors = [];
		$queries = $this->queries;

		$this->queries = [];

		foreach ((new NodeFinder())->findInstanceOf($method, Expr\Assign::class) as $assign) {
			if ($assign->var instanceof Expr\Variable && is_string($assign->var->name)) {
				$this->queries[$assign->var->name][] = $assign->expr;
			}
		}

		$changes = $this->getChangesOfList($method->stmts ?? [], $errors, $parents);

		$this->queries = $queries;

		return $changes;
	}

	/**
	 * @param array<Node>         $nodes
	 * @param array<string, true> $errors  the variables that have an error if the permission is missing
	 * @param array<string, true> $parents
	 *
	 * @return array<array{string, int}>
	 */
	private function getChangesOfList(array $nodes, array &$errors, array $parents): array {
		$changes = [];

		foreach ($nodes as $node) {
			if ($node instanceof Stmt\If_) {
				$changes = array_merge($changes, $this->getChangesOfNode($node->cond, $errors, $parents));

				if ($this->isDenied($node->cond)) {
					if ($this->isEnd($node->stmts)) {
						return array_merge($changes, $this->getChangesOfList($node->stmts, $errors, $parents));
					}

					$errors += $this->getErrors($node->stmts);
				}

				// The code in this block only runs with the permission
				if (!$this->isAllowed($node->cond, $errors)) {
					$changes = array_merge($changes, $this->getChangesOfList($node->stmts, $errors, $parents));
				}

				foreach ($node->elseifs as $elseif) {
					$changes = array_merge($changes, $this->getChangesOfNode($elseif->cond, $errors, $parents));

					if (!$this->isDenied($node->cond) && !$this->isAllowed($elseif->cond, $errors)) {
						$changes = array_merge($changes, $this->getChangesOfList($elseif->stmts, $errors, $parents));
					}
				}

				if ($node->else && !$this->isDenied($node->cond)) {
					$changes = array_merge($changes, $this->getChangesOfList($node->else->stmts, $errors, $parents));
				}
			} else {
				$changes = array_merge($changes, $this->getChangesOfNode($node, $errors, $parents));

				// An error that is removed again does not stop anything
				if ($node instanceof Stmt\Expression && $node->expr instanceof Expr\Assign && $node->expr->var instanceof Expr\Variable) {
					$this->removeErrors($node->expr->var, $errors);
				}

				if ($node instanceof Stmt\Unset_) {
					foreach ($node->vars as $var) {
						$this->removeErrors($var, $errors);
					}
				}
			}
		}

		return $changes;
	}

	/**
	 * @param array<string, true> $errors
	 * @param array<string, true> $parents
	 *
	 * @return array<array{string, int}>
	 */
	private function getChangesOfNode(Node $node, array $errors, array $parents): array {
		$changes = [];

		$name = $this->getChange($node);

		if ($name) {
			$changes[] = [$name, $node->getStartLine()];
		}

		// Another method of the same class. The changes are reported where it is called.
		if ($node instanceof Expr\MethodCall && $this->isThis($node->var) && $node->name instanceof Identifier) {
			$method = $node->name->toLowerString();

			if (isset($this->methods[$method]) && !isset($parents[$method])) {
				foreach ($this->getChanges($this->methods[$method], $parents) as [$change]) {
					$changes[] = [$change, $node->getStartLine()];
				}
			}
		}

		foreach ($node->getSubNodeNames() as $key) {
			$child = $node->$key;

			if ($child instanceof Node) {
				$changes = array_merge($changes, $this->getChangesOfNode($child, $errors, $parents));
			} elseif (is_array($child)) {
				$inner = $errors;

				$changes = array_merge($changes, $this->getChangesOfList(array_filter($child, static fn ($value): bool => $value instanceof Node), $inner, $parents));
			}
		}

		return $changes;
	}

	/**
	 * Get the name of a call that changes data
	 */
	private function getChange(Node $node): string {
		if ($node instanceof Expr\FuncCall && $node->name instanceof Name) {
			$function = $node->name->toLowerString();
			$mode = $function === 'fopen' && isset($node->getArgs()[1]) ? $node->getArgs()[1]->value : null;

			if (in_array($function, self::FUNCTIONS, true) || ($mode && (!$mode instanceof String_ || !in_array($mode->value, ['r', 'rb'], true)))) {
				return $function . '()';
			}
		}

		if (!$node instanceof Expr\MethodCall || !$node->var instanceof Expr\PropertyFetch || !$this->isThis($node->var->var) || !$node->var->name instanceof Identifier) {
			return '';
		}

		$object = $node->var->name->name;
		$method = $node->name instanceof Identifier ? $node->name->name : '{...}';

		// The methods of a model that only read start with "get". Everything else counts as a change, except for the thumbnails.
		if (str_starts_with($object, 'model_') && !str_starts_with($method, 'get') && ($object !== 'model_tool_image' || $method !== 'resize')) {
			return $object . '->' . $method . '()';
		}

		if ($object === 'db' && $method === 'query') {
			if (!$node->getArgs() || !$this->isRead($node->getArgs()[0]->value)) {
				return 'db->query()';
			}
		}

		return '';
	}

	/**
	 * Check if a query only reads. If it is in a variable, this looks at every value that the method gives to it.
	 */
	private function isRead(Expr $sql): bool {
		while ($sql instanceof Expr\BinaryOp\Concat) {
			$sql = $sql->left;
		}

		if ($sql instanceof Expr\Variable && is_string($sql->name)) {
			$queries = $this->queries[$sql->name] ?? [];

			foreach ($queries as $query) {
				if ($query instanceof Expr\Variable || !$this->isRead($query)) {
					return false;
				}
			}

			return (bool)$queries;
		}

		return $sql instanceof String_ && preg_match('/^\s*(SELECT|SHOW)\s/i', $sql->value);
	}

	/**
	 * Check if a condition is always true without the permission
	 */
	private function isDenied(Expr $expr): bool {
		if ($expr instanceof Expr\BinaryOp\BooleanOr) {
			return $this->isDenied($expr->left) || $this->isDenied($expr->right);
		}

		return $expr instanceof Expr\BooleanNot && $this->isPermission($expr->expr);
	}

	/**
	 * Check if a condition is never true without the permission
	 *
	 * @param array<string, true> $errors
	 */
	private function isAllowed(Expr $expr, array $errors): bool {
		if ($expr instanceof Expr\BinaryOp\BooleanAnd) {
			return $this->isAllowed($expr->left, $errors) || $this->isAllowed($expr->right, $errors);
		}

		if ($expr instanceof Expr\BooleanNot || $expr instanceof Expr\Empty_) {
			$var = $expr->expr instanceof Expr\Isset_ && count($expr->expr->vars) === 1 ? $expr->expr->vars[0] : $expr->expr;

			return isset($errors[$this->getName($var)]);
		}

		return $this->isPermission($expr);
	}

	private function isPermission(Expr $expr): bool {
		return $expr instanceof Expr\MethodCall
			&& $expr->name instanceof Identifier && $expr->name->toLowerString() === 'haspermission'
			&& $expr->var instanceof Expr\PropertyFetch && $this->isThis($expr->var->var) && $expr->var->name instanceof Identifier && $expr->var->name->name === 'user'
			&& count($expr->getArgs()) === 2 && $expr->getArgs()[0]->value instanceof String_ && $expr->getArgs()[0]->value->value === 'modify';
	}

	/**
	 * @param array<Stmt> $stmts
	 */
	private function isEnd(array $stmts): bool {
		$last = end($stmts);

		return $last instanceof Stmt\Return_ || ($last instanceof Stmt\Expression && ($last->expr instanceof Expr\Throw_ || $last->expr instanceof Expr\Exit_));
	}

	/**
	 * Get the variables that a check fills with an error, such as $json and $json['error']
	 *
	 * @param array<Stmt> $stmts
	 *
	 * @return array<string, true>
	 */
	private function getErrors(array $stmts): array {
		$errors = [];

		foreach ($stmts as $stmt) {
			if ($stmt instanceof Stmt\Expression && $stmt->expr instanceof Expr\Assign) {
				$var = $stmt->expr->var;

				$errors[$this->getName($var)] = true;

				while ($var instanceof Expr\ArrayDimFetch) {
					$var = $var->var;

					$errors[$this->getName($var)] = true;
				}
			}
		}

		unset($errors['']);

		return $errors;
	}

	/**
	 * @param array<string, true> $errors
	 */
	private function removeErrors(Expr $var, array &$errors): void {
		// If the key is not known, it can be any key
		while (!$this->getName($var) && $var instanceof Expr\ArrayDimFetch) {
			$var = $var->var;
		}

		$name = $this->getName($var);

		foreach (array_keys($errors) as $error) {
			if ($error === $name || str_starts_with($error, $name . '[') || str_starts_with($name, $error . '[')) {
				unset($errors[$error]);
			}
		}
	}

	/**
	 * Get a name for a variable, or for a constant key of it
	 */
	private function getName(Node $node): string {
		if ($node instanceof Expr\Variable && is_string($node->name)) {
			return '$' . $node->name;
		}

		if ($node instanceof Expr\ArrayDimFetch && $node->dim instanceof String_ && $this->getName($node->var)) {
			return $this->getName($node->var) . '[' . $node->dim->value . ']';
		}

		return '';
	}

	private function isThis(Expr $expr): bool {
		return $expr instanceof Expr\Variable && $expr->name === 'this';
	}
}
