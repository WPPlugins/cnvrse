<?php
/**
 * This file is part of Cnvrse Lite .
 *
 * Copyright (C) 2010-2025, Renzo Johnson (email: renzo at cnvrse.com)
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code, or visit:
 * https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Cnvrse
 */

namespace Cnvrse\Shared;

use ReflectionClass;
use ReflectionNamedType;
use InvalidArgumentException;

/**
 * Dependency Injection Container
 */
final class Tanu_Container {
	/**
	 * Registered bindings
	 *
	 * @var array
	 */
	private array $bindings = array();

	/**
	 * Singleton instances
	 *
	 * @var array
	 */
	private array $instances = array();

	/**
	 * Resolved instances cache
	 *
	 * @var array
	 */
	private array $resolved = array();

	/**
	 * Bind an interface to implementation
	 *
	 * @param string $abstract Interface or abstract class.
	 * @param mixed  $concrete Implementation class or closure.
	 * @return void
	 */
	public function bind( string $abstract, $concrete ): void {
		$this->bindings[ $abstract ] = $concrete;
		// Clear resolved cache for this abstract.
		unset( $this->resolved[ $abstract ] );
	}

	/**
	 * Register a singleton
	 *
	 * @param string $abstract Class name.
	 * @param mixed  $concrete Optional implementation.
	 * @return void
	 */
	public function singleton( string $abstract, $concrete = null ): void {
		$this->bind( $abstract, $concrete ? $concrete : $abstract );
		$this->instances[ $abstract ] = null; // Mark as singleton.
	}

	/**
	 * Make an instance with auto-resolution
	 *
	 * @param string $abstract Class to instantiate.
	 * @param array  $parameters Optional constructor parameters.
	 * @return object
	 * @throws InvalidArgumentException If class cannot be resolved.
	 */
	public function make( string $abstract, array $parameters = array() ) {
		// Return singleton if exists.
		if ( isset( $this->instances[ $abstract ] ) && null !== $this->instances[ $abstract ] ) {
			return $this->instances[ $abstract ];
		}

		// Check if already resolved.
		if ( isset( $this->resolved[ $abstract ] ) && empty( $parameters ) ) {
			return $this->resolved[ $abstract ];
		}

		// Get concrete implementation.
		$concrete = $this->bindings[ $abstract ] ?? $abstract;

		// If binding is a closure, execute it.
		if ( $concrete instanceof \Closure ) {
			$object = $concrete( $this );
		} else {
			$object = $this->build( $concrete, $parameters );
		}

		// Store singleton if marked.
		if ( array_key_exists( $abstract, $this->instances ) ) {
			$this->instances[ $abstract ] = $object;
		}

		// Cache resolved instance.
		if ( empty( $parameters ) ) {
			$this->resolved[ $abstract ] = $object;
		}

		return $object;
	}

	/**
	 * Build a concrete instance
	 *
	 * @param string $concrete Class name.
	 * @param array  $parameters Constructor parameters.
	 * @return object
	 * @throws InvalidArgumentException If class cannot be instantiated.
	 */
	private function build( string $concrete, array $parameters = array() ) {
		// Check if class exists.
		if ( ! class_exists( $concrete ) ) {
			throw new InvalidArgumentException( esc_html( "Class {$concrete} does not exist" ) );
		}

		$reflection = new ReflectionClass( $concrete );

		// Check if instantiable.
		if ( ! $reflection->isInstantiable() ) {
			throw new InvalidArgumentException( esc_html( "Class {$concrete} is not instantiable" ) );
		}

		$constructor = $reflection->getConstructor();

		// No constructor, create instance.
		if ( ! $constructor ) {
			return new $concrete();
		}

		// Get constructor parameters.
		$dependencies = array();
		foreach ( $constructor->getParameters() as $param ) {
			$name = $param->getName();

			// Use provided parameter if exists.
			if ( isset( $parameters[ $name ] ) ) {
				$dependencies[] = $parameters[ $name ];
				continue;
			}

			// Try to auto-resolve type-hinted dependencies.
			$type = $param->getType();

			// PHP 7.4+ type handling.
			if ( $type instanceof ReflectionNamedType && ! $type->isBuiltin() ) {
				try {
					$dependencies[] = $this->make( $type->getName() );
				} catch ( InvalidArgumentException $e ) {
					// Use default value if available.
					if ( $param->isDefaultValueAvailable() ) {
						$dependencies[] = $param->getDefaultValue();
					} else {
						throw new InvalidArgumentException(
							esc_html( "Cannot resolve dependency {$name} for {$concrete}" )
						);
					}
				}
			} elseif ( $param->isDefaultValueAvailable() ) {
				$dependencies[] = $param->getDefaultValue();
			} else {
				throw new InvalidArgumentException(
					esc_html( "Cannot resolve parameter {$name} for {$concrete}" )
				);
			}
		}

		return $reflection->newInstanceArgs( $dependencies );
	}

	/**
	 * Check if binding exists
	 *
	 * @param string $abstract Abstract or interface.
	 * @return bool
	 */
	public function bound( string $abstract ): bool {
		return isset( $this->bindings[ $abstract ] ) ||
				isset( $this->instances[ $abstract ] ) ||
				class_exists( $abstract );
	}

	/**
	 * Clear all bindings and instances
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->bindings  = array();
		$this->instances = array();
		$this->resolved  = array();
	}
}
