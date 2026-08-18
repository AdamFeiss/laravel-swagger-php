<?php

namespace AdamFeiss\SwaggerPhp\Processors;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\File;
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
     * a runtime method call, invisible to reflection; a source-level
     * grep across the scanned paths is the closest available signal,
     * and misses a call located outside them (most often a conditional
     * call, or one made from an app's service provider that isn't
     * itself part of `paths.scan`).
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
        if ($this->globalWrappingDisabled !== null) {
            return $this->globalWrappingDisabled;
        }

        foreach (config('swagger-php.paths.scan', []) as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            foreach (File::allFiles($dir) as $file) {
                if (str_contains($file->getContents(), '::withoutWrapping()')) {
                    return $this->globalWrappingDisabled = true;
                }
            }
        }

        return $this->globalWrappingDisabled = false;
    }
}
