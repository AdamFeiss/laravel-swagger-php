<?php

namespace AdamFeiss\SwaggerPhp\Processors;

use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Generator;

/**
 * `content: new OA\JsonContent(ref: SomeResource::class)` documents the
 * resource's own shape, flat. Laravel wraps that shape in a top-level
 * `data` key by default (`JsonResource::$wrap`), unless wrapping was
 * turned off. Detect the wrap and nest the ref under a `data`-named
 * property instead, so the schema matches what the endpoint actually
 * returns.
 *
 * Runs before OpenApi\Processors\AugmentRefs, same as ApplyRoutePaths and
 * DeriveSchemaProperties — `ref` is still the bare class-name string set
 * by the attribute at this point, not yet resolved to a component path.
 */
class ApplyResourceWrapping
{
    protected ?bool $globalWrappingDisabled = null;

    public function __invoke(Analysis $analysis): void
    {
        foreach ($analysis->getAnnotationsOfType(OA\JsonContent::class) as $content) {
            if (!is_string($content->ref) || $content->ref === Generator::UNDEFINED) {
                continue;
            }

            $class = ltrim($content->ref, '\\');

            if (!class_exists($class) || !is_a($class, JsonResource::class, true)) {
                continue;
            }

            $wrapKey = $this->wrapKey($class);

            if ($wrapKey === null) {
                continue;
            }

            $property = new OA\Property(['property' => $wrapKey, 'ref' => $class]);
            $analysis->addAnnotation($property, $property->_context);

            $content->properties = [$property];
            $content->ref = Generator::UNDEFINED;
        }
    }

    /**
     * Null means "not wrapped": either the resource class itself sets
     * `public static $wrap = null;`, which overrides the global default
     * for that class specifically, or wrapping was turned off globally
     * via `JsonResource::withoutWrapping()`. The class's own default is
     * a static property declaration — reflectable. The global switch is
     * a runtime method call, invisible to reflection — `swagger-php.
     * wrapping.enabled` is the only signal for it, since a source-level
     * grep would miss a call outside `paths.scan` (an app's service
     * provider, most often) and risks false positives besides.
     */
    protected function wrapKey(string $class): ?string
    {
        $defaults = (new \ReflectionClass($class))->getDefaultProperties();
        $wrap = array_key_exists('wrap', $defaults) ? $defaults['wrap'] : 'data';

        if ($wrap === null || $this->globalWrappingDisabled()) {
            return null;
        }

        return $wrap;
    }

    protected function globalWrappingDisabled(): bool
    {
        return $this->globalWrappingDisabled ??= !config('swagger-php.wrapping.enabled', true);
    }
}
