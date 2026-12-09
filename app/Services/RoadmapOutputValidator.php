<?php

namespace App\Services;

use stdClass;
use UnexpectedValueException;

class RoadmapOutputValidator
{
    public const RESOURCE_TYPES = ['video', 'article', 'documentation', 'course', 'youtube_playlist'];

    /**
     * @param  list<string>  $titles
     * @return array<string, mixed>
     */
    public function responseSchema(array $titles): array
    {
        $text = ['type' => 'string'];
        $order = ['type' => 'integer'];
        $object = static fn (array $properties): array => [
            'type' => 'object', 'properties' => $properties,
            'required' => array_keys($properties), 'additionalProperties' => false,
        ];
        $list = static fn (array $items): array => ['type' => 'array', 'items' => $items, 'minItems' => 1];
        $skill = $object([
            'concepts' => $list($object(['conceptName' => $text, 'order' => $order])),
            'resources' => $list($object([
                'title' => $text, 'resourceType' => $text + ['enum' => self::RESOURCE_TYPES], 'url' => $text,
            ])) + ['maxItems' => 1],
            'suggestedProject' => $object([
                'title' => $text, 'description' => $text, 'requiredConcepts' => $list($text),
            ]),
        ]);

        return $object(array_fill_keys($titles, ['$ref' => '#/$defs/skill'])) + ['$defs' => ['skill' => $skill]];
    }

    /** @param list<string> $titles */
    public function fromProvider(string $json, array $titles): stdClass
    {
        $byTitle = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $this->fields($byTitle, $titles);
        $skills = [];
        foreach ($titles as $index => $title) {
            $skill = $byTitle->{$title};
            $this->fields($skill, ['concepts', 'resources', 'suggestedProject']);
            $skill->title = $title;
            $skill->order = $index + 1;
            $skills[] = $skill;
        }

        return $this->validate(json_encode(['mainSkills' => $skills], JSON_THROW_ON_ERROR), $titles);
    }

    /** @param list<string> $orderedSkillNames Missing skills in Naqlah's prerequisite order. */
    public function validate(string $json, array $orderedSkillNames): stdClass
    {
        $plan = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $this->fields($plan, ['mainSkills']);
        $skills = $this->items($plan->mainSkills, 'mainSkills');
        $titles = [];

        foreach ($skills as $index => $skill) {
            $this->fields($skill, ['title', 'order', 'concepts', 'resources', 'suggestedProject']);
            $titles[] = $this->label($skill->title);
            $this->order($skill->order, $index);
            $names = [];
            foreach ($this->items($skill->concepts, 'concepts') as $position => $concept) {
                $this->fields($concept, ['conceptName', 'order']);
                $names[] = $this->label($concept->conceptName);
                $this->order($concept->order, $position);
            }
            if (count(array_unique($names)) !== count($names)) {
                throw new UnexpectedValueException('Duplicate concept within a main skill.');
            }

            $resources = $this->items($skill->resources, 'resources');
            if (count($resources) !== 1) {
                throw new UnexpectedValueException('Each main skill requires exactly one resource.');
            }
            $resource = $resources[0];
            $this->fields($resource, ['title', 'resourceType', 'url']);
            $this->label($resource->title);
            $url = $this->label($resource->url);
            if (! in_array($resource->resourceType, self::RESOURCE_TYPES, true)
                || ! filter_var($url, FILTER_VALIDATE_URL)
                || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
                throw new UnexpectedValueException('Invalid learning resource type or web URL.');
            }

            $project = $skill->suggestedProject;
            $this->fields($project, ['title', 'description', 'requiredConcepts']);
            $this->label($project->title);
            $this->label($project->description);
            $required = array_map($this->label(...), $this->items($project->requiredConcepts, 'requiredConcepts'));
            sort($required, SORT_STRING);
            sort($names, SORT_STRING);
            if ($required !== $names) {
                throw new UnexpectedValueException('The project must list every concept exactly once.');
            }
        }

        if ($titles !== $orderedSkillNames || count(array_unique($titles)) !== count($titles)) {
            throw new UnexpectedValueException('Main skills must match the supplied skills and prerequisite order.');
        }

        return $plan;
    }

    /** @param list<string> $expected */
    private function fields(mixed $value, array $expected): void
    {
        $actual = $value instanceof stdClass ? array_keys(get_object_vars($value)) : [];
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            throw new UnexpectedValueException('Expected exactly the fields '.implode(', ', $expected).'.');
        }
    }

    /** @return array<int,mixed> */
    private function items(mixed $value, string $field): array
    {
        if (! is_array($value) || $value === []) {
            throw new UnexpectedValueException("$field must be a nonempty JSON array.");
        }

        return $value;
    }

    private function label(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new UnexpectedValueException('Expected nonempty text.');
        }

        return $value;
    }

    private function order(mixed $order, int $index): void
    {
        if ($order !== $index + 1) {
            throw new UnexpectedValueException('Order must be sequential starting at 1.');
        }
    }
}
