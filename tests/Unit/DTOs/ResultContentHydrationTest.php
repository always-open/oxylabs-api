<?php

namespace AlwaysOpen\OxylabsApi\Tests\Unit\DTOs;

use AlwaysOpen\OxylabsApi\DTOs\Amazon\AmazonPricingResponse;
use AlwaysOpen\OxylabsApi\DTOs\Amazon\AmazonProductResponse;
use AlwaysOpen\OxylabsApi\DTOs\Amazon\AmazonProductResult;
use AlwaysOpen\OxylabsApi\DTOs\Amazon\AmazonProductResultContent;
use AlwaysOpen\OxylabsApi\DTOs\Amazon\AmazonResponse;
use AlwaysOpen\OxylabsApi\OxylabsApiClient;
use AlwaysOpen\OxylabsApi\Tests\BaseTest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Spatie\LaravelData\Casts\Cast;
use Spatie\LaravelData\Exceptions\CannotCreateData;
use Spatie\LaravelData\Support\Creation\CreationContext;
use Spatie\LaravelData\Support\DataProperty;

class ResultContentHydrationTest extends BaseTest
{
    /**
     * A parsed product result whose single review lacks its required `id`.
     */
    private function productPayloadWithReviewMissingId(): array
    {
        $payload = json_decode($this->getFixtureJsonContent('amazon_product_response.json'), true);

        $payload['results'] = [$payload['results'][0]];
        $review = $payload['results'][0]['content']['reviews'][0];
        unset($review['id']);
        $payload['results'][0]['content']['reviews'] = [$review];

        return $payload;
    }

    public function test_product_content_missing_a_required_nested_field_names_the_field(): void
    {
        try {
            AmazonProductResponse::from($this->productPayloadWithReviewMissingId());
            $this->fail('Expected the content hydration to fail.');
        } catch (CannotCreateData $e) {
            $this->assertStringContainsString('`content`', $e->getMessage());
            $this->assertStringContainsString(AmazonProductResultContent::class, $e->getMessage());
            $this->assertStringContainsString('AmazonReview', $e->getMessage());
            $this->assertStringContainsString('Parameters missing: id.', $e->getMessage());
            $this->assertInstanceOf(CannotCreateData::class, $e->getPrevious());
        }
    }

    public function test_generic_amazon_content_missing_a_required_nested_field_names_the_field(): void
    {
        $this->expectException(CannotCreateData::class);
        $this->expectExceptionMessage('Parameters missing: id.');

        AmazonResponse::from($this->productPayloadWithReviewMissingId());
    }

    public function test_pricing_content_missing_a_required_field_names_the_field(): void
    {
        $payload = json_decode($this->getFixtureJsonContent('amazon_pricing_cannot_parse.json'), true);
        unset($payload['results'][0]['content']['title']);

        $this->expectException(CannotCreateData::class);
        $this->expectExceptionMessage('Parameters missing: title.');

        AmazonPricingResponse::from($payload);
    }

    public function test_client_surfaces_the_named_field_instead_of_the_union_type_error(): void
    {
        Config::set('oxylabs-api.request_logging_enabled', false);
        Http::fake([
            'data.oxylabs.io/v1/queries/7340820181859465217/results?type=parsed' => Http::response($this->productPayloadWithReviewMissingId(), 200),
        ]);

        $client = new OxylabsApiClient(username: 'user', password: 'pass');

        $this->expectException(CannotCreateData::class);
        $this->expectExceptionMessage('Parameters missing: id.');

        $client->getAmazonProductResult('7340820181859465217');
    }

    public function test_documented_optional_nested_fields_may_be_absent(): void
    {
        $response = AmazonProductResponse::from(
            $this->getFixtureJsonContent('amazon_product_optional_nested_fields.json')
        );

        $content = $response->results[0]->content;

        $this->assertInstanceOf(AmazonProductResultContent::class, $content);
        $this->assertNull($content->buybox[0]->delivery_details[0]->date);
        $this->assertNull($content->buybox[0]->delivery_details[1]->type);
        $this->assertNull($content->buybox[1]->delivery_details[0]->date->by);
        $this->assertNull($content->variation[0]->dimensions);
        $this->assertSame('B00JTX7SH2', $content->variation[0]->asin);
    }

    public function test_string_content_still_hydrates_as_a_string(): void
    {
        $response = AmazonProductResponse::from(
            $this->getFixtureJsonContent('amazon_product_listing_faulted2.json')
        );

        $this->assertIsString($response->results[0]->content);
    }

    public function test_creation_context_settings_reach_the_content(): void
    {
        $uppercase = new class implements Cast
        {
            public function cast(DataProperty $property, mixed $value, array $properties, CreationContext $context): mixed
            {
                return strtoupper($value);
            }
        };

        $result = AmazonProductResult::factory()
            ->withCast('string', $uppercase)
            ->from([
                'content' => ['asin' => 'b0846g5n74', 'title' => 'Folding table'],
                'page' => 1,
                'url' => 'https://www.amazon.com/dp/b0846g5n74',
                'job_id' => '7362153370909442049',
                'is_render_forced' => false,
                'status_code' => 200,
            ]);

        $this->assertSame('HTTPS://WWW.AMAZON.COM/DP/B0846G5N74', $result->url);
        $this->assertSame('FOLDING TABLE', $result->content->title);
        $this->assertSame('B0846G5N74', $result->content->asin);
    }

    public function test_hydrated_content_object_is_kept_as_is(): void
    {
        $content = AmazonProductResultContent::from(['asin' => 'B0846G5N74']);

        $result = AmazonProductResult::from([
            'content' => $content,
            'page' => 1,
            'url' => 'https://www.amazon.com/dp/B0846G5N74',
            'job_id' => '7362153370909442049',
            'is_render_forced' => false,
            'status_code' => 200,
        ]);

        $this->assertSame($content, $result->content);
    }
}
