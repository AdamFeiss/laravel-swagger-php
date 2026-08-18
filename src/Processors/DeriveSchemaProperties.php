<?php

namespace AdamFeiss\SwaggerPhp\Processors;

use Illuminate\Database\Eloquent\Model;
use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Generator;

/**
 * A consumer writing #[OA\Schema] on a plain response object does not want
 * to repeat every field as #[OA\Property] as well — the class's own typed
 * properties already say what the shape is. Reflect them instead of
 * requiring that duplication.
 */
class DeriveSchemaProperties
{
    public function __invoke(Analysis $analysis): void
    {
        foreach (array_keys($analysis->classes) as $fqcn) {
            $schema = $analysis->getAnnotationForSource($fqcn, OA\Schema::class);

            if ($schema instanceof OA\Schema) {
                $this->fill($schema, ltrim($fqcn, '\\'), $analysis);
            }
        }
    }

    protected function fill(OA\Schema $schema, string $class, Analysis $analysis): void
    {
        if ($schema->properties !== Generator::UNDEFINED || !class_exists($class)) {
            return;
        }

        if (is_a($class, Model::class, true)) {
            $this->fillFromModel($schema, $class, $analysis);

            return;
        }

        $properties = [];
        $required = [];
        $reflection = new \ReflectionClass($class);

        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || $property->getDeclaringClass()->getName() !== $reflection->getName()) {
                continue;
            }

            $config = $this->buildProperty($property, $analysis);
            $annotation = new OA\Property($config);
            $analysis->addAnnotation($annotation, $annotation->_context);
            $properties[] = $annotation;

            if (!($config['nullable'] ?? false)) {
                $required[] = $property->getName();
            }
        }

        if ($properties === []) {
            return;
        }

        $schema->properties = $properties;

        if ($schema->required === Generator::UNDEFINED && $required !== []) {
            $schema->required = $required;
        }
    }

    protected function fillFromModel(OA\Schema $schema, string $class, Analysis $analysis): void
    {
        $defaults = (new \ReflectionClass($class))->getDefaultProperties();

        $casts = $defaults['casts'] ?? [];
        $fillable = $defaults['fillable'] ?? [];
        $hidden = $defaults['hidden'] ?? [];
        $primaryKey = $defaults['primaryKey'] ?? 'id';
        $keyType = $defaults['keyType'] ?? 'int';
        $timestamps = $defaults['timestamps'] ?? true;

        $names = [$primaryKey, ...$fillable, ...array_keys($casts)];
        $names = array_values(array_unique($names));

        if ($timestamps) {
            $names[] = 'created_at';
            $names[] = 'updated_at';
        }

        $properties = [];

        foreach ($names as $name) {
            if (in_array($name, $hidden, true)) {
                continue;
            }

            $config = ['property' => $name];

            if ($name === $primaryKey) {
                $config['type'] = $keyType === 'int' ? 'integer' : 'string';
            } elseif ($name === 'created_at' || $name === 'updated_at') {
                $config['type'] = 'string';
                $config['format'] = 'date-time';
            } elseif (array_key_exists($name, $casts)) {
                $config += $this->mapCast($casts[$name]);
            }

            $annotation = new OA\Property($config);
            $analysis->addAnnotation($annotation, $annotation->_context);
            $properties[] = $annotation;
        }

        if ($properties === []) {
            return;
        }

        $schema->properties = $properties;
    }

    protected function mapCast(string $cast): array
    {
        $cast = explode(':', $cast, 2)[0];

        if (enum_exists($cast)) {
            return $this->mapEnum($cast);
        }

        return match ($cast) {
            'int', 'integer' => ['type' => 'integer'],
            'float', 'double', 'decimal' => ['type' => 'number'],
            'string' => ['type' => 'string'],
            'bool', 'boolean' => ['type' => 'boolean'],
            'array', 'json', 'collection' => ['type' => 'array'],
            'date', 'datetime', 'immutable_date', 'immutable_datetime', 'timestamp' => ['type' => 'string', 'format' => 'date-time'],
            default => ['type' => 'object'],
        };
    }

    protected function buildProperty(\ReflectionProperty $property, Analysis $analysis): array
    {
        $config = ['property' => $property->getName()];
        $type = $property->getType();

        if ($type instanceof \ReflectionNamedType) {
            $config += $this->mapType($type, $analysis);

            if ($type->allowsNull()) {
                $config['nullable'] = true;
            }
        }

        return $config;
    }

    protected function mapType(\ReflectionNamedType $type, Analysis $analysis): array
    {
        $name = $type->getName();

        if (enum_exists($name)) {
            return $this->mapEnum($name);
        }

        if (is_a($name, \DateTimeInterface::class, true)) {
            return ['type' => 'string', 'format' => 'date-time'];
        }

        $scalar = match ($name) {
            'int' => 'integer',
            'float' => 'number',
            'string' => 'string',
            'bool' => 'boolean',
            'array' => 'array',
            default => null,
        };

        if ($scalar !== null) {
            return ['type' => $scalar];
        }

        if (class_exists($name) && $analysis->getAnnotationForSource($name, OA\Schema::class) instanceof OA\Schema) {
            return ['ref' => $name];
        }

        return ['type' => 'object'];
    }

    protected function mapEnum(string $name): array
    {
        $reflection = new \ReflectionEnum($name);
        $cases = $reflection->getCases();

        if ($reflection->isBacked()) {
            return [
                'type' => (string) $reflection->getBackingType() === 'int' ? 'integer' : 'string',
                'enum' => array_map(fn ($case) => $case->getBackingValue(), $cases),
            ];
        }

        return [
            'type' => 'string',
            'enum' => array_map(fn ($case) => $case->getName(), $cases),
        ];
    }
}
