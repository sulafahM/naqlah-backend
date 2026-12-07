<?php

use App\Services\RoadmapOutputValidator;

function reactRoadmapExample(): stdClass
{
    return json_decode(file_get_contents(__DIR__.'/../Fixtures/react-roadmap.json'), flags: JSON_THROW_ON_ERROR);
}

it('accepts the proposed resource types', function (string $type) {
    $plan = reactRoadmapExample();
    $plan->mainSkills[0]->resources[0]->resourceType = $type;
    $result = (new RoadmapOutputValidator)->validate(json_encode($plan), ['React']);
    expect($result->mainSkills[0]->title)->toBe('React');
})->with(['video', 'article', 'documentation', 'course', 'youtube_playlist']);

it('rejects invalid roadmap content', function (Closure $change) {
    $plan = reactRoadmapExample();
    $change($plan->mainSkills[0]);
    expect(fn () => (new RoadmapOutputValidator)->validate(json_encode($plan), ['React']))
        ->toThrow(UnexpectedValueException::class);
})->with([
    'missing project concept' => [fn ($s) => array_pop($s->suggestedProject->requiredConcepts)],
    'duplicate concept' => [fn ($s) => $s->concepts[1]->conceptName = 'JSX'],
    'out of order' => [fn ($s) => $s->concepts[0]->order = 2],
    'missing resource' => [fn ($s) => $s->resources = []],
    'extra resource' => [fn ($s) => $s->resources[] = $s->resources[0]],
    'unknown resource type' => [fn ($s) => $s->resources[0]->resourceType = 'podcast'],
    'invalid URL' => [fn ($s) => $s->resources[0]->url = 'invalid'],
    'unexpected skill' => [fn ($s) => $s->title = 'CSS'],
    'empty project' => [fn ($s) => $s->suggestedProject->description = ' '],
    'extra field' => [fn ($s) => $s->id = 1],
]);

it('rejects malformed JSON and empty plans', function () {
    $validator = new RoadmapOutputValidator;
    expect(fn () => $validator->validate('{', ['React']))->toThrow(JsonException::class);
    expect(fn () => $validator->validate('{"mainSkills":[]}', ['React']))->toThrow(UnexpectedValueException::class);
});
