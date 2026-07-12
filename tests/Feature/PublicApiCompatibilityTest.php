<?php

declare(strict_types=1);

namespace Zarbinco\LaravelVandar\Tests\Feature;

use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use Zarbinco\LaravelVandar\Contracts\VandarRequestData;
use Zarbinco\LaravelVandar\DTO\IpgSendData;
use Zarbinco\LaravelVandar\DTO\RefundCreateData;
use Zarbinco\LaravelVandar\DTO\SettlementCreateData;
use Zarbinco\LaravelVandar\DTO\VandarResponse;
use Zarbinco\LaravelVandar\Http\PendingVandarRequest;
use Zarbinco\LaravelVandar\Http\VandarClient;
use Zarbinco\LaravelVandar\LaravelVandar;
use Zarbinco\LaravelVandar\Resources\IpgResource;
use Zarbinco\LaravelVandar\Resources\RefundResource;
use Zarbinco\LaravelVandar\Resources\SettlementResource;
use Zarbinco\LaravelVandar\Token\TokenManager;

/**
 * @phpstan-type PropertyContract array{type: string, visibility: string, readonly: bool}
 * @phpstan-type InheritanceContract array{parent: string, catchable_as: array<int, string>, interfaces: array<int, string>}
 */
final class PublicApiCompatibilityTest extends TestCase
{
    public function test_public_api_manifest_matches_runtime_signatures(): void
    {
        foreach ($this->publicApiManifest() as $class => $expectedMethods) {
            $this->assertTrue(class_exists($class) || interface_exists($class), "{$class} must exist");

            /** @var class-string $class */
            $differences = self::signatureDifferences(
                $class,
                $expectedMethods,
                $this->runtimeSignatures($class),
            );

            $this->assertSame([], $differences, implode(PHP_EOL, $differences));
        }
    }

    public function test_public_api_property_manifest_matches_runtime_properties(): void
    {
        foreach ($this->publicApiPropertyManifest() as $class => $expectedProperties) {
            $this->assertTrue(class_exists($class), "{$class} must exist");

            /** @var class-string $class */
            $differences = self::propertyDifferences(
                $class,
                $expectedProperties,
                $this->runtimePropertyContracts($class),
            );

            $this->assertSame([], $differences, implode(PHP_EOL, $differences));
        }
    }

    public function test_public_exception_hierarchy_manifest_matches_runtime_hierarchy(): void
    {
        foreach ($this->publicApiInheritanceManifest() as $class => $expectedInheritance) {
            $this->assertTrue(class_exists($class), "{$class} must exist");

            /** @var class-string $class */
            $differences = self::inheritanceDifferences(
                $class,
                $expectedInheritance,
                $this->runtimeInheritanceContract($class, $expectedInheritance['catchable_as']),
            );

            $this->assertSame([], $differences, implode(PHP_EOL, $differences));
        }
    }

    public function test_manifest_scope_is_curated_for_supported_consumer_api(): void
    {
        $manifest = $this->publicApiManifest();
        $properties = $this->publicApiPropertyManifest();
        $inheritance = $this->publicApiInheritanceManifest();

        foreach ([
            LaravelVandar::class,
            VandarClient::class,
            IpgResource::class,
            SettlementResource::class,
            RefundResource::class,
            VandarResponse::class,
            VandarRequestData::class,
            IpgSendData::class,
            SettlementCreateData::class,
            RefundCreateData::class,
        ] as $class) {
            $this->assertArrayHasKey($class, $manifest);
        }

        $this->assertArrayHasKey('sendData', $manifest[IpgResource::class]);
        $this->assertArrayHasKey('createData', $manifest[SettlementResource::class]);
        $this->assertArrayHasKey('storeData', $manifest[SettlementResource::class]);
        $this->assertArrayHasKey('createData', $manifest[RefundResource::class]);
        $this->assertArrayHasKey('transactionData', $manifest[RefundResource::class]);
        $this->assertArrayHasKey('hasDecodedJson', $manifest[VandarResponse::class]);
        $this->assertArrayHasKey('decodedJson', $manifest[VandarResponse::class]);
        $this->assertArrayHasKey('jsonScalar', $manifest[VandarResponse::class]);
        $this->assertArrayHasKey('__construct', $manifest[IpgSendData::class]);
        $this->assertArrayHasKey('__construct', $manifest[SettlementCreateData::class]);
        $this->assertArrayHasKey('__construct', $manifest[RefundCreateData::class]);
        $this->assertArrayHasKey('__construct', $manifest[VandarResponse::class]);
        $this->assertArrayHasKey('__construct', $manifest['Zarbinco\\LaravelVandar\\DTO\\IpgCallbackVerificationResult']);
        $this->assertArrayHasKey('__construct', $manifest['Zarbinco\\LaravelVandar\\DTO\\TokenSet']);
        $this->assertArrayHasKey('amount', $properties[IpgSendData::class]);
        $this->assertArrayHasKey('trackId', $properties[SettlementCreateData::class]);
        $this->assertArrayHasKey('trackId', $properties[RefundCreateData::class]);
        $this->assertArrayHasKey('Zarbinco\\LaravelVandar\\Exceptions\\VandarRequestException', $inheritance);
        $this->assertArrayHasKey('Zarbinco\\LaravelVandar\\Exceptions\\VandarAuthenticationException', $inheritance);

        $this->assertArrayNotHasKey(PendingVandarRequest::class, $manifest);
        $this->assertArrayNotHasKey(TokenManager::class, $manifest);
    }

    public function test_signature_comparison_detects_incompatible_changes_but_allows_additions(): void
    {
        $expected = ['send' => 'send(payload:array):Response'];

        $this->assertSame([], self::signatureDifferences('DemoApi', $expected, [
            'send' => 'send(payload:array):Response',
            'sendData' => 'sendData(data:DemoData):Response',
        ]));

        $this->assertSame([
            'DemoApi::send is missing from the runtime public API.',
        ], self::signatureDifferences('DemoApi', $expected, []));

        $differences = self::signatureDifferences('DemoApi', $expected, [
            'send' => 'send(data:array):Response',
        ]);

        $this->assertCount(1, $differences);
        $this->assertStringContainsString('DemoApi::send signature changed.', $differences[0]);
        $this->assertStringContainsString('Expected: send(payload:array):Response', $differences[0]);
        $this->assertStringContainsString('Actual:   send(data:array):Response', $differences[0]);
    }

    public function test_signature_comparison_detects_constructor_changes(): void
    {
        $expected = [
            '__construct' => '__construct(amount:string|int, callbackUrl:?string=null):none',
        ];

        foreach ([
            'rename' => '__construct(value:string|int, callbackUrl:?string=null):none',
            'reorder' => '__construct(callbackUrl:?string=null, amount:string|int):none',
            'type' => '__construct(amount:int, callbackUrl:?string=null):none',
            'default' => '__construct(amount:string|int, callbackUrl:?string=\'default\'):none',
        ] as $case => $actualSignature) {
            $differences = self::signatureDifferences('DemoData', $expected, [
                '__construct' => $actualSignature,
            ]);

            $this->assertCount(1, $differences, $case);
            $this->assertStringContainsString('DemoData::__construct signature changed.', $differences[0]);
        }

        $this->assertSame([
            'DemoData::__construct is missing from the runtime public API.',
        ], self::signatureDifferences('DemoData', $expected, []));
    }

    public function test_signature_formatter_records_reference_and_variadic_modifiers(): void
    {
        $subject = new class
        {
            /**
             * @return array<int, string>
             */
            public function normal(string $value): array
            {
                return [$value];
            }

            /**
             * @return array<int, string>
             */
            public function reference(string &$value): array
            {
                return [$value];
            }

            /**
             * @return array<int, string>
             */
            public function variadic(string ...$value): array
            {
                return array_values($value);
            }

            /**
             * @return array<int, string>
             */
            public function referenceVariadic(string &...$value): array
            {
                return array_values($value);
            }

            /**
             * @return array<int, string>
             */
            public function &returnsReference(): array
            {
                static $value = [];

                return $value;
            }

            /**
             * @param  mixed  $value
             * @return mixed
             */
            public function noDeclaredType($value)
            {
                return $value;
            }

            public function unionA(int|string $value): int|string
            {
                return $value;
            }

            public function unionB(string|int $value): string|int
            {
                return $value;
            }

            public function intersectionA(\Iterator&\Countable $value): \Iterator&\Countable
            {
                return $value;
            }

            public function intersectionB(\Countable&\Iterator $value): \Countable&\Iterator
            {
                return $value;
            }
        };

        $this->assertSame('normal(value:string):array', self::methodSignature(new ReflectionMethod($subject, 'normal')));
        $this->assertSame('reference(&value:string):array', self::methodSignature(new ReflectionMethod($subject, 'reference')));
        $this->assertSame('variadic(...value:string):array', self::methodSignature(new ReflectionMethod($subject, 'variadic')));
        $this->assertSame('referenceVariadic(&...value:string):array', self::methodSignature(new ReflectionMethod($subject, 'referenceVariadic')));
        $this->assertSame('&returnsReference():array', self::methodSignature(new ReflectionMethod($subject, 'returnsReference')));
        $this->assertSame('noDeclaredType(value:none):none', self::methodSignature(new ReflectionMethod($subject, 'noDeclaredType')));

        $unionA = new ReflectionMethod($subject, 'unionA');
        $unionB = new ReflectionMethod($subject, 'unionB');
        $intersectionA = new ReflectionMethod($subject, 'intersectionA');
        $intersectionB = new ReflectionMethod($subject, 'intersectionB');

        $unionAClass = $unionA->getDeclaringClass();
        $unionBClass = $unionB->getDeclaringClass();
        $intersectionAClass = $intersectionA->getDeclaringClass();
        $intersectionBClass = $intersectionB->getDeclaringClass();

        $this->assertSame('int|string', self::typeString($unionA->getParameters()[0]->getType(), $unionAClass));
        $this->assertSame('int|string', self::typeString($unionB->getParameters()[0]->getType(), $unionBClass));
        $this->assertSame('int|string', self::typeString($unionA->getReturnType(), $unionAClass));
        $this->assertSame('int|string', self::typeString($unionB->getReturnType(), $unionBClass));
        $this->assertSame('Countable&Iterator', self::typeString($intersectionA->getParameters()[0]->getType(), $intersectionAClass));
        $this->assertSame('Countable&Iterator', self::typeString($intersectionB->getParameters()[0]->getType(), $intersectionBClass));
        $this->assertSame('Countable&Iterator', self::typeString($intersectionA->getReturnType(), $intersectionAClass));
        $this->assertSame('Countable&Iterator', self::typeString($intersectionB->getReturnType(), $intersectionBClass));
    }

    public function test_signature_formatter_canonicalizes_self_parent_and_static_types(): void
    {
        $selfAccept = new ReflectionMethod(SelfTypeFixture::class, 'accept');
        $selfNullable = new ReflectionMethod(SelfTypeFixture::class, 'nullable');
        $selfLateStatic = new ReflectionMethod(SelfTypeFixture::class, 'lateStatic');
        $childParent = new ReflectionMethod(ChildTypeFixture::class, 'acceptParent');

        $this->assertSame(
            'accept(value:Zarbinco\\LaravelVandar\\Tests\\Feature\\SelfTypeFixture):Zarbinco\\LaravelVandar\\Tests\\Feature\\SelfTypeFixture',
            self::methodSignature($selfAccept),
        );
        $this->assertSame(
            'nullable(value:?Zarbinco\\LaravelVandar\\Tests\\Feature\\SelfTypeFixture):?Zarbinco\\LaravelVandar\\Tests\\Feature\\SelfTypeFixture',
            self::methodSignature($selfNullable),
        );
        $this->assertSame('lateStatic():static', self::methodSignature($selfLateStatic));
        $this->assertSame(
            'acceptParent(value:Zarbinco\\LaravelVandar\\Tests\\Feature\\ParentTypeFixture):Zarbinco\\LaravelVandar\\Tests\\Feature\\ParentTypeFixture',
            self::methodSignature($childParent),
        );
    }

    public function test_signature_comparison_detects_reference_variadic_and_return_reference_changes(): void
    {
        $cases = [
            'normal parameter became reference' => [
                ['send' => 'send(value:string):array'],
                ['send' => 'send(&value:string):array'],
            ],
            'normal parameter became variadic' => [
                ['send' => 'send(value:string):array'],
                ['send' => 'send(...value:string):array'],
            ],
            'variadic parameter became normal' => [
                ['send' => 'send(...value:string):array'],
                ['send' => 'send(value:string):array'],
            ],
            'normal method became return reference' => [
                ['send' => 'send():array'],
                ['send' => '&send():array'],
            ],
            'return reference method became normal' => [
                ['send' => '&send():array'],
                ['send' => 'send():array'],
            ],
        ];

        foreach ($cases as $case => [$expected, $actual]) {
            $differences = self::signatureDifferences('DemoApi', $expected, $actual);

            $this->assertCount(1, $differences, $case);
            $this->assertStringContainsString('DemoApi::send signature changed.', $differences[0]);
        }

        $this->assertSame([], self::signatureDifferences('DemoApi', [
            'send' => 'send(value:string):array',
        ], [
            'send' => 'send(value:string):array',
            'receive' => '&receive(...value:string):array',
        ]));
    }

    public function test_property_comparison_detects_breaking_property_changes_but_allows_additions(): void
    {
        $expected = [
            'amount' => [
                'type' => 'string|int',
                'visibility' => 'public',
                'readonly' => true,
            ],
        ];

        $this->assertSame([], self::propertyDifferences('DemoData', $expected, [
            'amount' => [
                'type' => 'string|int',
                'visibility' => 'public',
                'readonly' => true,
            ],
            'extra' => [
                'type' => 'string',
                'visibility' => 'public',
                'readonly' => true,
            ],
        ]));

        $this->assertSame([
            'DemoData::$amount is missing from the runtime public API.',
        ], self::propertyDifferences('DemoData', $expected, []));

        foreach ([
            'visibility' => ['type' => 'string|int', 'visibility' => 'private', 'readonly' => true],
            'readonly' => ['type' => 'string|int', 'visibility' => 'public', 'readonly' => false],
            'type' => ['type' => 'int', 'visibility' => 'public', 'readonly' => true],
        ] as $case => $actualProperty) {
            $differences = self::propertyDifferences('DemoData', $expected, [
                'amount' => $actualProperty,
            ]);

            $this->assertCount(1, $differences, $case);
            $this->assertStringContainsString('DemoData::$amount contract changed.', $differences[0]);
        }
    }

    public function test_inheritance_comparison_detects_parent_and_catchability_changes(): void
    {
        $expected = [
            'parent' => 'BaseException',
            'catchable_as' => ['BaseException', 'Throwable'],
            'interfaces' => ['Throwable'],
        ];

        $this->assertSame([], self::inheritanceDifferences('DemoException', $expected, [
            'parent' => 'BaseException',
            'catchable_as' => ['BaseException', 'Throwable'],
            'interfaces' => ['Throwable', 'Stringable'],
        ]));

        foreach ([
            'parent' => ['parent' => 'OtherException', 'catchable_as' => ['BaseException', 'Throwable'], 'interfaces' => ['Throwable']],
            'catchable' => ['parent' => 'BaseException', 'catchable_as' => ['Throwable'], 'interfaces' => ['Throwable']],
            'interface' => ['parent' => 'BaseException', 'catchable_as' => ['BaseException', 'Throwable'], 'interfaces' => []],
        ] as $case => $actualInheritance) {
            $differences = self::inheritanceDifferences('DemoException', $expected, $actualInheritance);

            $this->assertCount(1, $differences, $case);
        }
    }

    /**
     * @param  array<string, string>  $expected
     * @param  array<string, string>  $actual
     * @return array<int, string>
     */
    private static function signatureDifferences(string $class, array $expected, array $actual): array
    {
        $differences = [];

        foreach ($expected as $method => $signature) {
            if (! array_key_exists($method, $actual)) {
                $differences[] = "{$class}::{$method} is missing from the runtime public API.";

                continue;
            }

            if ($actual[$method] !== $signature) {
                $differences[] = "{$class}::{$method} signature changed."
                    .PHP_EOL."Expected: {$signature}"
                    .PHP_EOL."Actual:   {$actual[$method]}";
            }
        }

        return $differences;
    }

    /**
     * @param  array<string, PropertyContract>  $expected
     * @param  array<string, PropertyContract>  $actual
     * @return array<int, string>
     */
    private static function propertyDifferences(string $class, array $expected, array $actual): array
    {
        $differences = [];

        foreach ($expected as $property => $contract) {
            if (! array_key_exists($property, $actual)) {
                $differences[] = "{$class}::\${$property} is missing from the runtime public API.";

                continue;
            }

            if ($actual[$property] !== $contract) {
                $differences[] = "{$class}::\${$property} contract changed."
                    .PHP_EOL.'Expected: '.self::propertyContractString($contract)
                    .PHP_EOL.'Actual:   '.self::propertyContractString($actual[$property]);
            }
        }

        return $differences;
    }

    /**
     * @param  InheritanceContract  $expected
     * @param  InheritanceContract  $actual
     * @return array<int, string>
     */
    private static function inheritanceDifferences(string $class, array $expected, array $actual): array
    {
        $differences = [];

        if ($actual['parent'] !== $expected['parent']) {
            $differences[] = "{$class} parent changed."
                .PHP_EOL."Expected: {$expected['parent']}"
                .PHP_EOL."Actual:   {$actual['parent']}";
        }

        foreach ($expected['catchable_as'] as $expectedCatchable) {
            if (! in_array($expectedCatchable, $actual['catchable_as'], true)) {
                $differences[] = "{$class} is no longer catch-compatible as {$expectedCatchable}.";
            }
        }

        foreach ($expected['interfaces'] as $expectedInterface) {
            if (! in_array($expectedInterface, $actual['interfaces'], true)) {
                $differences[] = "{$class} no longer implements {$expectedInterface}.";
            }
        }

        return $differences;
    }

    /**
     * @param  class-string  $class
     * @return array<string, string>
     */
    private function runtimeSignatures(string $class): array
    {
        $reflection = new ReflectionClass($class);
        $signatures = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() !== $reflection->getName()) {
                continue;
            }

            if (str_starts_with($method->getName(), '__') && ! $method->isConstructor()) {
                continue;
            }

            $signatures[$method->getName()] = self::methodSignature($method);
        }

        ksort($signatures);

        return $signatures;
    }

    /**
     * @param  class-string  $class
     * @return array<string, PropertyContract>
     */
    private function runtimePropertyContracts(string $class): array
    {
        $reflection = new ReflectionClass($class);
        $contracts = [];

        foreach ($reflection->getProperties() as $property) {
            if ($property->getDeclaringClass()->getName() !== $reflection->getName()) {
                continue;
            }

            $contracts[$property->getName()] = [
                'type' => self::typeString($property->getType(), $property->getDeclaringClass()),
                'visibility' => self::propertyVisibility($property),
                'readonly' => $property->isReadOnly(),
            ];
        }

        ksort($contracts);

        return $contracts;
    }

    /**
     * @param  class-string  $class
     * @param  array<int, string>  $expectedCatchableTypes
     * @return InheritanceContract
     */
    private function runtimeInheritanceContract(string $class, array $expectedCatchableTypes): array
    {
        $reflection = new ReflectionClass($class);
        $parent = $reflection->getParentClass();
        $catchableAs = [];

        foreach ($expectedCatchableTypes as $expectedCatchableType) {
            if (is_a($class, $expectedCatchableType, true)) {
                $catchableAs[] = $expectedCatchableType;
            }
        }

        return [
            'parent' => $parent instanceof ReflectionClass ? $parent->getName() : 'none',
            'catchable_as' => $catchableAs,
            'interfaces' => $reflection->getInterfaceNames(),
        ];
    }

    private static function methodSignature(ReflectionMethod $method): string
    {
        $declaringClass = $method->getDeclaringClass();
        $parameters = array_map(
            static fn (ReflectionParameter $parameter): string => self::parameterSignature($parameter, $declaringClass),
            $method->getParameters(),
        );

        return ($method->isStatic() ? 'static ' : '')
            .($method->returnsReference() ? '&' : '')
            .$method->getName()
            .'('.implode(', ', $parameters).'):'
            .self::typeString($method->getReturnType(), $declaringClass);
    }

    /**
     * @param  ReflectionClass<object>  $declaringClass
     */
    private static function parameterSignature(ReflectionParameter $parameter, ReflectionClass $declaringClass): string
    {
        return ($parameter->isPassedByReference() ? '&' : '')
            .($parameter->isVariadic() ? '...' : '')
            .$parameter->getName()
            .':'
            .self::typeString($parameter->getType(), $declaringClass)
            .self::defaultSignature($parameter);
    }

    /**
     * @param  ReflectionClass<object>  $declaringClass
     */
    private static function typeString(?ReflectionType $type, ReflectionClass $declaringClass): string
    {
        if ($type === null) {
            return 'none';
        }

        if ($type instanceof ReflectionNamedType) {
            return self::namedTypeString($type, $declaringClass);
        }

        if ($type instanceof ReflectionUnionType) {
            $types = array_map(
                static fn (ReflectionType $member): string => self::typeString($member, $declaringClass),
                $type->getTypes(),
            );

            $hasNull = in_array('null', $types, true);
            $types = array_values(array_filter(
                $types,
                static fn (string $member): bool => $member !== 'null',
            ));

            sort($types, SORT_STRING);

            if ($hasNull) {
                $types[] = 'null';
            }

            if (count($types) === 2 && $hasNull && $types[0] !== 'mixed') {
                return '?'.$types[0];
            }

            return implode('|', $types);
        }

        if ($type instanceof ReflectionIntersectionType) {
            $types = array_map(
                static fn (ReflectionType $member): string => self::typeString($member, $declaringClass),
                $type->getTypes(),
            );

            sort($types, SORT_STRING);

            return implode('&', $types);
        }

        throw new LogicException('Unsupported reflection type: '.$type::class);
    }

    /**
     * @param  ReflectionClass<object>  $declaringClass
     */
    private static function namedTypeString(ReflectionNamedType $type, ReflectionClass $declaringClass): string
    {
        $name = $type->getName();

        if ($name === 'self') {
            $name = $declaringClass->getName();
        }

        if ($name === 'parent') {
            $parent = $declaringClass->getParentClass();

            if ($parent !== false) {
                $name = $parent->getName();
            }
        }

        if (
            $type->allowsNull()
            && $name !== 'mixed'
            && $name !== 'null'
        ) {
            return '?'.$name;
        }

        return $name;
    }

    private static function defaultSignature(ReflectionParameter $parameter): string
    {
        if (! $parameter->isDefaultValueAvailable()) {
            return '';
        }

        $default = $parameter->getDefaultValue();

        return match (true) {
            $default === null => '=null',
            $default === [] => '=[]',
            $default === true => '=true',
            $default === false => '=false',
            is_string($default) => '='.var_export($default, true),
            is_int($default), is_float($default) => '='.(string) $default,
            default => '=unrepresentable:'.get_debug_type($default),
        };
    }

    private static function propertyVisibility(ReflectionProperty $property): string
    {
        return match (true) {
            $property->isPublic() => 'public',
            $property->isProtected() => 'protected',
            default => 'private',
        };
    }

    /**
     * @param  PropertyContract  $contract
     */
    private static function propertyContractString(array $contract): string
    {
        return sprintf(
            '%s %s %s',
            $contract['visibility'],
            $contract['readonly'] ? 'readonly' : 'mutable',
            $contract['type'],
        );
    }

    /**
     * @return array<class-string, array<string, string>>
     */
    private function publicApiManifest(): array
    {
        $manifest = require dirname(__DIR__).DIRECTORY_SEPARATOR.'Fixtures'.DIRECTORY_SEPARATOR.'public-api.php';

        $this->assertIsArray($manifest);

        foreach ($manifest as $class => $methods) {
            $this->assertIsString($class);
            $this->assertIsArray($methods);

            foreach ($methods as $method => $signature) {
                $this->assertIsString($method);
                $this->assertIsString($signature);
            }
        }

        /** @var array<class-string, array<string, string>> $manifest */
        return $manifest;
    }

    /**
     * @return array<class-string, array<string, PropertyContract>>
     */
    private function publicApiPropertyManifest(): array
    {
        $manifest = require dirname(__DIR__).DIRECTORY_SEPARATOR.'Fixtures'.DIRECTORY_SEPARATOR.'public-api-properties.php';

        $this->assertIsArray($manifest);

        foreach ($manifest as $class => $properties) {
            $this->assertIsString($class);
            $this->assertIsArray($properties);

            foreach ($properties as $property => $contract) {
                $this->assertIsString($property);
                $this->assertIsArray($contract);
                $this->assertIsString($contract['type'] ?? null);
                $this->assertSame('public', $contract['visibility'] ?? null);
                $this->assertIsBool($contract['readonly'] ?? null);
            }
        }

        /** @var array<class-string, array<string, PropertyContract>> $manifest */
        return $manifest;
    }

    /**
     * @return array<class-string, InheritanceContract>
     */
    private function publicApiInheritanceManifest(): array
    {
        $manifest = require dirname(__DIR__).DIRECTORY_SEPARATOR.'Fixtures'.DIRECTORY_SEPARATOR.'public-api-inheritance.php';

        $this->assertIsArray($manifest);

        foreach ($manifest as $class => $contract) {
            $this->assertIsString($class);
            $this->assertIsArray($contract);
            $this->assertIsString($contract['parent'] ?? null);
            $this->assertIsArray($contract['catchable_as'] ?? null);
            $this->assertIsArray($contract['interfaces'] ?? null);
        }

        /** @var array<class-string, InheritanceContract> $manifest */
        return $manifest;
    }
}

final class SelfTypeFixture
{
    public function accept(self $value): self
    {
        return $value;
    }

    public function nullable(?self $value): ?self
    {
        return $value;
    }

    public function lateStatic(): static
    {
        return $this;
    }
}

class ParentTypeFixture {}

final class ChildTypeFixture extends ParentTypeFixture
{
    public function acceptParent(parent $value): parent
    {
        return $value;
    }
}
