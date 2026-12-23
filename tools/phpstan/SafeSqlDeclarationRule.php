<?php

namespace Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Node\InFunctionNode;
use PHPStan\Node\PropertyAssignNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Accessory\AccessoryLiteralStringType;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeTraverser;

/**
 * SafeSqlTypeExtension trusts a method or property that is declared as "literal-string", but PHPStan only checks such a declaration
 * from level 7 on. So check it here.
 *
 * @implements Rule<Node>
 */
class SafeSqlDeclarationRule implements Rule {
	public function getNodeType(): string {
		return Node::class;
	}

	public function processNode(Node $node, Scope $scope): array {
		if ($node instanceof Node\Stmt\Return_ && $node->expr && $scope->getFunction() && !$scope->isInAnonymousFunction()) {
			$message = $this->check($scope->getFunction()->getReturnType(), $scope->getType($node->expr)) ? '' : 'This method has to return a "literal-string", but the value can contain something that is not escaped.';
		} elseif ($node instanceof PropertyAssignNode) {
			$message = $this->check($this->getPropertyType($node->getPropertyFetch(), $scope), $scope->getType($node->getAssignedExpr())) ? '' : 'This property has to be a "literal-string", but the value can contain something that is not escaped.';
		} elseif ($node instanceof InClassMethodNode || $node instanceof InFunctionNode) {
			$function = $node instanceof InClassMethodNode ? $node->getMethodReflection() : $node->getFunctionReflection();
			$message = '';

			foreach ($function->getParameters() as $parameter) {
				if ($this->isDeclared($parameter->getType())) {
					$message = 'Parameter $' . $parameter->getName() . ' is a "literal-string", but the callers are not checked. Escape the values in this method instead.';
				}
			}
		} else {
			return [];
		}

		return $message ? [RuleErrorBuilder::message($message)->identifier('opencart.unsafeSql')->build()] : [];
	}

	/**
	 * Get the declared type. The scope only has the type of the value that the property has at this moment.
	 */
	private function getPropertyType(PropertyFetch|StaticPropertyFetch $fetch, Scope $scope): Type {
		if ($fetch instanceof PropertyFetch) {
			$class = $scope->getType($fetch->var);
		} else {
			$class = $fetch->class instanceof Name ? $scope->resolveTypeByName($fetch->class) : $scope->getType($fetch->class);
		}

		if (!$fetch->name instanceof Identifier || !$class->hasProperty($fetch->name->name)->yes()) {
			return new MixedType();
		}

		return $class->getProperty($fetch->name->name, $scope)->getWritableType();
	}

	private function check(Type $declared, Type $value): bool {
		return !$this->isDeclared($declared) || $declared->isSuperTypeOf($value)->yes();
	}

	/**
	 * Check if a type is a "literal-string", or an array that contains one
	 */
	private function isDeclared(Type $type): bool {
		$declared = false;

		TypeTraverser::map($type, function(Type $type, callable $traverse) use (&$declared): Type {
			$declared = $declared || $type instanceof AccessoryLiteralStringType;

			return $traverse($type);
		});

		return $declared;
	}
}
