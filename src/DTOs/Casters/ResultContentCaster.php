<?php

namespace AlwaysOpen\OxylabsApi\DTOs\Casters;

use Spatie\LaravelData\Casts\Cast;
use Spatie\LaravelData\Casts\Uncastable;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use Spatie\LaravelData\Support\Creation\CreationContext;
use Spatie\LaravelData\Support\DataProperty;

/**
 * Hydrates a result's `Content|string` property from a parsed payload and lets a
 * hydration failure surface.
 *
 * For a union-typed property laravel-data swallows the CannotCreateData raised
 * while building the content object and passes the raw array on, so the result's
 * constructor fails with "must be of type …Content|string, array given" and the
 * missing or malformed field is lost. This cast builds the content object itself,
 * with the caller's creation context, and rethrows the failure with the property
 * it came from.
 *
 * Strings (raw HTML, empty content) and already-built objects fall through to
 * laravel-data's own handling unchanged.
 */
class ResultContentCaster implements Cast
{
    public function cast(DataProperty $property, mixed $value, array $properties, CreationContext $context): mixed
    {
        $contentClass = $property->type->dataClass;

        if (! is_array($value) || $contentClass === null) {
            return Uncastable::create();
        }

        try {
            return $contentClass::factory($context)->from($value);
        } catch (CannotCreateData $e) {
            throw new CannotCreateData(
                "Could not hydrate `{$property->name}` of `{$property->className}` as `{$contentClass}`: {$e->getMessage()}",
                previous: $e,
            );
        }
    }
}
