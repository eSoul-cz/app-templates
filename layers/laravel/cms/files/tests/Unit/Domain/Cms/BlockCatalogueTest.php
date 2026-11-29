<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Cms;

use App\Domain\Cms\Blocks\BlockCatalogue;
use App\Domain\Cms\Blocks\BlockField;
use App\Domain\Cms\Blocks\BlockFieldType;
use App\Domain\Cms\Blocks\BlockType;
use PHPUnit\Framework\TestCase;

final class BlockCatalogueTest extends TestCase
{
    public function test_every_text_field_of_the_standard_catalogue_has_a_maximum_length(): void
    {
        foreach (BlockCatalogue::standard()->types as $type) {
            foreach ($type->fields as $field) {
                if (in_array($field->type, [BlockFieldType::Text, BlockFieldType::Textarea, BlockFieldType::Image], true)) {
                    self::assertNotNull($field->maxLength, "{$type->name}.{$field->name} has no maximum length");
                }
            }
        }
    }

    public function test_describe_lists_the_types_with_required_maximum_lengths_allowed_values_and_hints(): void
    {
        self::assertSame([
            ['type' => 'heading', 'fields' => [
                ['name' => 'level', 'type' => 'choice', 'required' => true, 'allowedValues' => ['2', '3'], 'default' => '2'],
                ['name' => 'text', 'type' => 'text', 'required' => true, 'maxLength' => 255],
            ]],
            ['type' => 'text', 'fields' => [
                ['name' => 'body', 'type' => 'textarea', 'required' => true, 'maxLength' => 20000, 'hint' => 'Plain text. A blank line starts a new paragraph.'],
            ]],
            ['type' => 'image', 'fields' => [
                ['name' => 'image', 'type' => 'image', 'required' => true, 'maxLength' => 255],
                ['name' => 'alt', 'type' => 'text', 'required' => true, 'maxLength' => 255, 'hint' => 'Describe the image for screen readers.'],
                ['name' => 'caption', 'type' => 'text', 'required' => false, 'maxLength' => 255],
            ]],
        ], BlockCatalogue::standard()->describe());
    }

    public function test_the_json_schema_of_the_blocks_is_generated_from_the_types(): void
    {
        $schema = BlockCatalogue::standard()->blocksJsonSchema();

        self::assertSame('array', $schema['type']);
        self::assertCount(3, $schema['items']['oneOf']);

        $heading = $schema['items']['oneOf'][0];
        self::assertSame(['const' => 'heading'], $heading['properties']['type']);
        self::assertSame(['type', 'data'], $heading['required']);
        self::assertFalse($heading['additionalProperties']);
        self::assertFalse($heading['properties']['data']['additionalProperties']);
        self::assertSame(['level', 'text'], $heading['properties']['data']['required']);
        self::assertSame(['type' => 'string', 'enum' => ['2', '3'], 'default' => '2'], $heading['properties']['data']['properties']['level']);
        self::assertSame(['type' => 'string', 'maxLength' => 255, 'minLength' => 1], $heading['properties']['data']['properties']['text']);

        $image = $schema['items']['oneOf'][2]['properties']['data'];
        self::assertSame(['image', 'alt'], $image['required']);
        self::assertSame(BlockField::IMAGE_PATH_PATTERN, $image['properties']['image']['pattern']);
        self::assertSame(
            ['anyOf' => [['type' => 'string', 'maxLength' => 255], ['type' => 'null']]],
            $image['properties']['caption'],
            'an optional field may be null',
        );
    }

    public function test_a_type_added_to_the_catalogue_is_in_its_description_and_schema(): void
    {
        $catalogue = new BlockCatalogue([
            ...BlockCatalogue::standard()->types,
            new BlockType('quote', [new BlockField('quote', BlockFieldType::Textarea, required: true, maxLength: 200, hint: 'The quotation.')]),
        ]);

        self::assertSame('quote', $catalogue->describe()[3]['type']);
        self::assertSame(['const' => 'quote'], $catalogue->blocksJsonSchema()['items']['oneOf'][3]['properties']['type']);
        self::assertSame(
            ['type' => 'string', 'maxLength' => 200, 'minLength' => 1, 'description' => 'The quotation.'],
            $catalogue->blocksJsonSchema()['items']['oneOf'][3]['properties']['data']['properties']['quote'],
        );
        self::assertSame($catalogue->find('quote'), $catalogue->types[3]);
        self::assertNull($catalogue->find('video'));
    }
}
