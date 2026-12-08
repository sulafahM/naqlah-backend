<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SplFileObject;

class RoadmapGenerator
{
    /** @return array<string, mixed> */
    public function inputs(int $pathId, int $userId): array
    {
        $path = DB::table('career_paths')->where('path_id', $pathId)->firstOrFail();
        $file = new SplFileObject(database_path('data/career_skill_profiles.csv'));
        $header = $file->fgetcsv(',', '"', '');
        abort_unless(is_array($header) && array_filter($header, 'is_string') === $header, 409, 'Invalid pathway profile.');
        $mapped = DB::table('career_path_skills as r')->join('skills as s', 's.skill_id', '=', 'r.skill_id')
            ->where('path_id', $pathId)->pluck('s.skill_id', 's.skill_name');
        $confirmed = DB::table('student_skills')->where('user_id', $userId)->whereNotNull('confirmed_at')
            ->pluck('skill_id')->all();
        $remaining = [];
        $known = [];
        $targets = [];
        $version = null;
        while (! $file->eof()) {
            $fields = $file->fgetcsv(',', '"', '');
            if ($fields === false || $fields === [null]) {
                continue;
            }
            $row = array_combine($header, $fields);
            if ($row['pathway'] !== $path->name) {
                continue;
            }
            $name = $row['canonical_skill'];
            $id = $row['score_eligible'] === 'true' ? $mapped->get($name) : DB::table('skills')->where('skill_name', $name)->value('skill_id');
            abort_if($id === null || $path->profile_version !== $row['profile_version'], 409, 'Pathway profile mapping or version is incomplete.');
            $version = $row['profile_version'];
            if (in_array($id, $confirmed, true)) {
                $known[] = $name;
            } else {
                $remaining[$name] = ['skill_id' => $id, 'title' => $name, 'objective' => $row['requirement'],
                    'classification' => $row['skill_class'], 'prerequisite' => $row['prerequisite_skill']];
            }
        }
        abort_if(! $version, 409, 'Profile unavailable.');
        abort_if(! $known && ! in_array('foundational', array_column($remaining, 'classification'), true), 409, 'Missing foundational requirements.');
        $available = $known;
        while ($remaining) {
            $before = count($remaining);
            foreach ($remaining as $name => $skill) {
                if ($skill['prerequisite'] === '' || in_array($skill['prerequisite'], $available, true)) {
                    $available[] = $name;
                    $targets[] = $skill;
                    unset($remaining[$name]);
                }
            }
            abort_if(count($remaining) === $before, 409, 'Profile contains an unresolved prerequisite.');
        }

        return ['pathway' => $path->name, 'profile_version' => $version, 'confirmed' => $known, 'targets' => $targets,
            'roadmap_type' => $known ? 'personalized' : 'foundational'];
    }

    /** @param array<string,mixed> $inputs */
    public function generate(array $inputs, RoadmapOutputValidator $validator): \stdClass
    {
        $prompt = 'Build a pathway-specific learning roadmap for a final-year computing student. '
            .'Use only the supplied targets in order, copy their titles exactly, and use their objectives and prerequisites. '
            .'For the foundational mode introduce beginner concepts first. Use this JSON structure: '
            .'{"mainSkills":[{"title":"...","order":1,"concepts":[{"conceptName":"...","order":1}],'
            .'"resources":[{"title":"...","resourceType":"documentation","url":"https://..."}],'
            .'"suggestedProject":{"title":"...","description":"...","requiredConcepts":["..."]}}]}. '
            .'Supply exactly one relevant learning resource per skill, choosing from '
            .implode(', ', RoadmapOutputValidator::RESOURCE_TYPES).'. Copy each conceptName verbatim into requiredConcepts exactly once, preserving case and punctuation. '
            .'Use sequential orders starting at 1. Do not invent market requirements or URLs. Inputs: '
            .json_encode($inputs, JSON_THROW_ON_ERROR);
        $titles = array_column($inputs['targets'], 'title');
        $json = $this->requestJson($prompt, $validator->responseSchema($titles));
        try {
            return $validator->validate($json, $titles);
        } catch (\JsonException|\UnexpectedValueException $error) {
            Log::warning('Generated roadmap failed validation.', ['rule' => $error->getMessage()]);
            abort(502, 'Generated roadmap failed validation.');
        }
    }

    /** @param array<string, mixed>|null $schema */
    public function requestJson(string $prompt, ?array $schema = null): string
    {
        $key = config('services.gemini.key');
        $model = config('services.gemini.model');
        abort_unless($key && $model, 503, 'Roadmap generation is not configured.');
        // Allow a slow generation to finish and leave time for validation and persistence.
        $phpLimit = (int) ini_get('max_execution_time');
        if ($phpLimit > 0 && $phpLimit < 60 && function_exists('set_time_limit') && @set_time_limit(60)) {
            $phpLimit = 60;
        }
        $timeout = $phpLimit > 0 ? max(1, min(45, $phpLimit - 10)) : 45;
        $fallback = trim((string) config('services.gemini.fallback_model'));
        $models = $fallback !== '' && $fallback !== $model ? [$model, $fallback] : [$model];
        $deadline = microtime(true) + $timeout;
        $payload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => array_filter(['responseMimeType' => 'application/json', 'responseJsonSchema' => $schema]),
        ];
        foreach ($models as $index => $attemptModel) {
            $remaining = $deadline - microtime(true);
            abort_if($remaining <= 0, 503, 'Roadmap provider unavailable. Please retry.');
            $attemptTimeout = $remaining / (count($models) - $index);
            try {
                $response = Http::withHeaders(['x-goog-api-key' => $key])
                    ->timeout($attemptTimeout)->connectTimeout(min(5, $attemptTimeout))
                    ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($attemptModel).':generateContent', $payload);
            } catch (ConnectionException) {
                Log::warning('Gemini connection failed or timed out', ['model' => $attemptModel]);
                if (isset($models[$index + 1])) {
                    continue;
                }
                abort(503, 'Roadmap provider unavailable. Please retry.');
            }
            if ($response->successful()) {
                return $this->responseText($response);
            }
            $status = $response->json('error.status');
            Log::warning('Gemini request failed', [
                'model' => $attemptModel, 'http_status' => $response->status(),
                'provider_status' => is_string($status) && preg_match('/^[A-Z_]{1,64}$/D', $status) ? $status : null,
            ]);
            if (! in_array($response->status(), [500, 502, 503, 504], true)) {
                break;
            }
        }
        abort(502, 'Roadmap provider returned an error.');
    }

    private function responseText(Response $response): string
    {
        $json = $response->json('candidates.0.content.parts.0.text');
        abort_unless(is_string($json), 502, 'Roadmap provider returned no content.');

        return $json;
    }
}
