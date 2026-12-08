<?php

namespace App\Services\Ai;

use App\Http\Resources\AttractionResource;
use App\Models\Attraction;
use App\Models\Business;
use App\Models\Province;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AiTripPlannerService
{
    /**
     * Generate a day-by-day trip plan grounded in real database attractions.
     * Supports both free-text prompt mode and structured form mode.
     *
     * @param  array<int, string>  $interests
     * @return array{
     *     source: string,
     *     title: string,
     *     summary: string,
     *     total_days: int,
     *     budget: float,
     *     estimated_entrance_cost: float,
     *     days: array<int, array<string, mixed>>,
     *     flat_items: array<int, array{attraction_id: int, day_number: int, visit_order: int}>
     * }
     */
    public function generate(
        ?Province $province = null,
        ?int $totalDays = null,
        ?float $budget = null,
        array $interests = [],
        string $travelStyle = 'balanced',
        ?string $notes = null,
        ?string $prompt = null,
    ): array {
        $resolvedProvince = $province ?? $this->detectProvinceFromPrompt($prompt);
        $resolvedDays = $totalDays ?? $this->detectDaysFromPrompt($prompt) ?? 2;
        $resolvedBudget = $budget ?? $this->detectBudgetFromPrompt($prompt) ?? 100.0;
        $destinationLabel = $resolvedProvince?->name ?? 'Cambodia';

        $attractionsQuery = Attraction::query()
            ->whereHas('province', fn ($q) => $q->where('status', 'active'))
            ->with(['province', 'category'])
            ->orderByDesc('average_rating')
            ->limit(40);

        if ($resolvedProvince !== null) {
            $attractionsQuery->where('province_id', $resolvedProvince->id);
        }

        /** @var Collection<int, Attraction> $attractions */
        $attractions = $attractionsQuery->get()->keyBy('id');

        if ($attractions->isEmpty()) {
            return [
                'source' => 'fallback',
                'title' => "{$resolvedDays}-Day {$destinationLabel} Trip",
                'summary' => "No attractions are currently listed for {$destinationLabel}.",
                'total_days' => $resolvedDays,
                'budget' => $resolvedBudget,
                'estimated_entrance_cost' => 0.0,
                'days' => [],
                'flat_items' => [],
            ];
        }

        $businessesQuery = Business::query()
            ->where('status', 'active')
            ->limit(10);

        if ($resolvedProvince !== null) {
            $businessesQuery->where('province_id', $resolvedProvince->id);
        }

        $businesses = $businessesQuery->get(['name', 'category', 'address']);

        $apiKey = (string) config('services.gemini.api_key', '');

        if ($apiKey !== '') {
            $aiPlan = $this->requestGeminiPlan(
                apiKey: $apiKey,
                destinationLabel: $destinationLabel,
                totalDays: $resolvedDays,
                budget: $resolvedBudget,
                interests: $interests,
                travelStyle: $travelStyle,
                notes: $notes,
                userPrompt: $prompt,
                attractions: $attractions,
                businesses: $businesses,
            );

            if ($aiPlan !== null) {
                $aiDays = isset($aiPlan['total_days']) ? min(max((int) $aiPlan['total_days'], 1), 14) : $resolvedDays;
                $aiBudget = isset($aiPlan['budget']) && is_numeric($aiPlan['budget']) && (float) $aiPlan['budget'] >= 0
                    ? round((float) $aiPlan['budget'], 2)
                    : $resolvedBudget;

                $finalDays = $totalDays ?? $aiDays;
                $finalBudget = $budget ?? $aiBudget;

                $normalized = $this->normalizePlan($aiPlan, $attractions, $destinationLabel, $finalDays, $finalBudget, 'gemini');

                if (count($normalized['flat_items']) > 0) {
                    return $normalized;
                }
            }
        }

        return $this->buildFallbackPlan(
            destinationLabel: $destinationLabel,
            totalDays: $resolvedDays,
            budget: $resolvedBudget,
            interests: $interests,
            travelStyle: $travelStyle,
            userPrompt: $prompt,
            attractions: $attractions,
        );
    }

    /**
     * Call Google Gemini REST API with structured JSON output.
     *
     * @param  array<int, string>  $interests
     * @param  Collection<int, Attraction>  $attractions
     * @param  Collection<int, Business>  $businesses
     * @return array<string, mixed>|null
     */
    private function requestGeminiPlan(
        string $apiKey,
        string $destinationLabel,
        int $totalDays,
        float $budget,
        array $interests,
        string $travelStyle,
        ?string $notes,
        ?string $userPrompt,
        Collection $attractions,
        Collection $businesses,
    ): ?array {
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $model = (string) config('services.gemini.model', 'gemini-2.5-flash');
        $timeout = (int) config('services.gemini.timeout', 30);

        $prompt = $this->buildPrompt(
            destinationLabel: $destinationLabel,
            totalDays: $totalDays,
            budget: $budget,
            interests: $interests,
            travelStyle: $travelStyle,
            notes: $notes,
            userPrompt: $userPrompt,
            attractions: $attractions,
            businesses: $businesses,
        );

        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->post("{$baseUrl}/models/{$model}:generateContent", [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.4,
                        'responseMimeType' => 'application/json',
                        'responseSchema' => $this->responseSchema(),
                    ],
                ]);

            if (! $response->successful()) {
                Log::warning('Gemini trip planner request failed.', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return null;
            }

            $text = data_get($response->json(), 'candidates.0.content.parts.0.text');

            if (! is_string($text) || trim($text) === '') {
                return null;
            }

            $decoded = json_decode($text, true);

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable $exception) {
            Log::warning('Gemini trip planner exception.', [
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Build the grounded prompt containing real database attractions.
     *
     * @param  array<int, string>  $interests
     * @param  Collection<int, Attraction>  $attractions
     * @param  Collection<int, Business>  $businesses
     */
    private function buildPrompt(
        string $destinationLabel,
        int $totalDays,
        float $budget,
        array $interests,
        string $travelStyle,
        ?string $notes,
        ?string $userPrompt,
        Collection $attractions,
        Collection $businesses,
    ): string {
        $attractionsPayload = $attractions->values()->map(fn (Attraction $attraction): array => [
            'id' => $attraction->id,
            'name' => $attraction->name,
            'province' => $attraction->province?->name,
            'category' => $attraction->category?->name,
            'entrance_fee_usd' => (float) $attraction->entrance_fee,
            'opening_hour' => $attraction->opening_hour,
            'closing_hour' => $attraction->closing_hour,
            'average_rating' => (float) $attraction->average_rating,
            'address' => $attraction->address,
        ])->all();

        $businessesPayload = $businesses->map(fn (Business $business): array => [
            'name' => $business->name,
            'category' => $business->category,
            'address' => $business->address,
        ])->all();

        $stopsPerDay = match ($travelStyle) {
            'relaxed' => '2 stops per day',
            'packed' => '4 to 5 stops per day',
            default => '3 stops per day',
        };

        $lines = [
            'You are a Cambodia Smart Tourism AI trip planner.',
        ];

        if ($userPrompt !== null && trim($userPrompt) !== '') {
            $lines[] = 'USER_REQUEST: '.trim($userPrompt);
            $lines[] = "Default fallback if not specified in USER_REQUEST: destination={$destinationLabel}, total_days={$totalDays}, budget=\${$budget} USD, style={$travelStyle} ({$stopsPerDay}).";
        } else {
            $interestText = count($interests) > 0 ? implode(', ', $interests) : 'general sightseeing';
            $lines[] = "Create a practical {$totalDays}-day itinerary for {$destinationLabel}, Cambodia.";
            $lines[] = "Traveler budget: \${$budget} USD total. Travel style: {$travelStyle} ({$stopsPerDay}).";
            $lines[] = "Traveler interests: {$interestText}.";
        }

        if ($notes !== null && trim($notes) !== '') {
            $lines[] = 'Extra traveler notes: '.trim($notes);
        }

        $lines[] = '';
        $lines[] = 'STRICT RULES:';
        $lines[] = '1. Use ONLY attraction_id values from the AVAILABLE_ATTRACTIONS JSON list below. Never invent IDs.';
        $lines[] = '2. Set total_days (1 to 14) and budget (USD) to match the user request or defaults.';
        $lines[] = '3. Assign each selected attraction to a day_number between 1 and total_days, with visit_order starting at 1 per day.';
        $lines[] = '4. Do not repeat the same attraction_id more than once.';
        $lines[] = '5. Keep total entrance fees reasonable for the budget and respect opening/closing hours.';
        $lines[] = '6. Keep title concise, summary under 2 sentences, and each item note concise (1 short sentence).';
        $lines[] = '';
        $lines[] = 'AVAILABLE_ATTRACTIONS:';
        $lines[] = (string) json_encode($attractionsPayload, JSON_UNESCAPED_UNICODE);
        $lines[] = '';
        $lines[] = 'LOCAL_BUSINESSES_FOR_TIPS:';
        $lines[] = (string) json_encode($businessesPayload, JSON_UNESCAPED_UNICODE);

        return implode("\n", $lines);
    }

    /**
     * JSON schema enforced by Gemini structured outputs.
     *
     * @return array<string, mixed>
     */
    private function responseSchema(): array
    {
        return [
            'type' => 'OBJECT',
            'properties' => [
                'title' => ['type' => 'STRING'],
                'summary' => ['type' => 'STRING'],
                'total_days' => ['type' => 'INTEGER'],
                'budget' => ['type' => 'NUMBER'],
                'days' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'day_number' => ['type' => 'INTEGER'],
                            'theme' => ['type' => 'STRING'],
                            'tip' => ['type' => 'STRING'],
                            'items' => [
                                'type' => 'ARRAY',
                                'items' => [
                                    'type' => 'OBJECT',
                                    'properties' => [
                                        'attraction_id' => ['type' => 'INTEGER'],
                                        'visit_order' => ['type' => 'INTEGER'],
                                        'note' => ['type' => 'STRING'],
                                    ],
                                    'required' => ['attraction_id', 'visit_order', 'note'],
                                ],
                            ],
                        ],
                        'required' => ['day_number', 'theme', 'tip', 'items'],
                    ],
                ],
            ],
            'required' => ['title', 'summary', 'total_days', 'budget', 'days'],
        ];
    }

    /**
     * Validate and normalize an AI-returned plan against real attractions.
     *
     * @param  array<string, mixed>  $rawPlan
     * @param  Collection<int, Attraction>  $attractions
     * @return array{
     *     source: string,
     *     title: string,
     *     summary: string,
     *     total_days: int,
     *     budget: float,
     *     estimated_entrance_cost: float,
     *     days: array<int, array<string, mixed>>,
     *     flat_items: array<int, array{attraction_id: int, day_number: int, visit_order: int}>
     * }
     */
    private function normalizePlan(
        array $rawPlan,
        Collection $attractions,
        string $destinationLabel,
        int $totalDays,
        float $budget,
        string $source,
    ): array {
        $usedIds = [];
        $flatItems = [];
        $normalizedDays = [];
        $estimatedEntranceCost = 0.0;

        $rawDays = is_array($rawPlan['days'] ?? null) ? $rawPlan['days'] : [];

        foreach ($rawDays as $dayIndex => $rawDay) {
            if (! is_array($rawDay)) {
                continue;
            }

            $dayNumber = (int) ($rawDay['day_number'] ?? ($dayIndex + 1));
            $dayNumber = min(max($dayNumber, 1), $totalDays);

            $rawItems = is_array($rawDay['items'] ?? null) ? $rawDay['items'] : [];
            $dayDestinations = [];
            $order = 1;

            foreach ($rawItems as $rawItem) {
                if (! is_array($rawItem)) {
                    continue;
                }

                $attractionId = (int) ($rawItem['attraction_id'] ?? 0);

                if (! $attractions->has($attractionId) || isset($usedIds[$attractionId])) {
                    continue;
                }

                /** @var Attraction $attraction */
                $attraction = $attractions->get($attractionId);
                $usedIds[$attractionId] = true;
                $estimatedEntranceCost += (float) $attraction->entrance_fee;

                $flatItems[] = [
                    'attraction_id' => $attractionId,
                    'day_number' => $dayNumber,
                    'visit_order' => $order,
                ];

                $dayDestinations[] = [
                    'attraction_id' => $attractionId,
                    'day_number' => $dayNumber,
                    'visit_order' => $order,
                    'note' => is_string($rawItem['note'] ?? null) ? trim($rawItem['note']) : null,
                    'attraction' => new AttractionResource($attraction),
                ];

                $order++;
            }

            if (count($dayDestinations) > 0) {
                $normalizedDays[] = [
                    'day_number' => $dayNumber,
                    'theme' => is_string($rawDay['theme'] ?? null) && trim($rawDay['theme']) !== ''
                        ? trim($rawDay['theme'])
                        : "Day {$dayNumber} in {$destinationLabel}",
                    'tip' => is_string($rawDay['tip'] ?? null) ? trim($rawDay['tip']) : null,
                    'destinations' => $dayDestinations,
                ];
            }
        }

        usort($normalizedDays, fn (array $a, array $b): int => $a['day_number'] <=> $b['day_number']);

        $title = is_string($rawPlan['title'] ?? null) && trim($rawPlan['title']) !== ''
            ? mb_substr(trim($rawPlan['title']), 0, 255)
            : "{$totalDays}-Day {$destinationLabel} Trip";

        $summary = is_string($rawPlan['summary'] ?? null) && trim($rawPlan['summary']) !== ''
            ? trim($rawPlan['summary'])
            : "A curated {$totalDays}-day itinerary exploring {$destinationLabel}.";

        return [
            'source' => $source,
            'title' => $title,
            'summary' => $summary,
            'total_days' => $totalDays,
            'budget' => round($budget, 2),
            'estimated_entrance_cost' => round($estimatedEntranceCost, 2),
            'days' => $normalizedDays,
            'flat_items' => $flatItems,
        ];
    }

    /**
     * Deterministic fallback planner when Gemini is unavailable or not configured.
     *
     * @param  array<int, string>  $interests
     * @param  Collection<int, Attraction>  $attractions
     * @return array{
     *     source: string,
     *     title: string,
     *     summary: string,
     *     total_days: int,
     *     budget: float,
     *     estimated_entrance_cost: float,
     *     days: array<int, array<string, mixed>>,
     *     flat_items: array<int, array{attraction_id: int, day_number: int, visit_order: int}>
     * }
     */
    private function buildFallbackPlan(
        string $destinationLabel,
        int $totalDays,
        float $budget,
        array $interests,
        string $travelStyle,
        ?string $userPrompt,
        Collection $attractions,
    ): array {
        $stopsPerDay = match ($travelStyle) {
            'relaxed' => 2,
            'packed' => 4,
            default => 3,
        };

        $normalizedInterests = array_map(
            fn (string $interest): string => mb_strtolower(trim($interest)),
            $interests
        );

        $promptLower = mb_strtolower((string) ($userPrompt ?? ''));

        $ranked = $attractions->values()->sortByDesc(function (Attraction $attraction) use ($normalizedInterests, $promptLower): float {
            $score = (float) $attraction->average_rating;
            $categoryName = mb_strtolower((string) ($attraction->category?->name ?? ''));
            $attractionName = mb_strtolower((string) $attraction->name);

            foreach ($normalizedInterests as $interest) {
                if ($interest !== '' && str_contains($categoryName, $interest)) {
                    $score += 5.0;
                    break;
                }
            }

            if ($promptLower !== '') {
                if ($categoryName !== '' && str_contains($promptLower, $categoryName)) {
                    $score += 4.0;
                }
                if ($attractionName !== '' && str_contains($promptLower, $attractionName)) {
                    $score += 6.0;
                }
            }

            return $score;
        })->values();

        $maxStops = $totalDays * $stopsPerDay;
        $selected = collect();
        $runningCost = 0.0;

        foreach ($ranked as $attraction) {
            if ($selected->count() >= $maxStops) {
                break;
            }

            $fee = (float) $attraction->entrance_fee;

            if ($budget > 0 && ($runningCost + $fee) > $budget && $selected->isNotEmpty()) {
                continue;
            }

            $selected->push($attraction);
            $runningCost += $fee;
        }

        if ($selected->isEmpty()) {
            $selected = $ranked->take($maxStops);
        }

        $chunks = $selected->chunk((int) max(1, ceil($selected->count() / $totalDays)));
        $rawDays = [];

        foreach ($chunks as $index => $chunk) {
            $dayNumber = $index + 1;
            $items = [];
            $order = 1;

            foreach ($chunk as $attraction) {
                $items[] = [
                    'attraction_id' => $attraction->id,
                    'visit_order' => $order,
                    'note' => "Visit {$attraction->name}.",
                ];
                $order++;
            }

            $rawDays[] = [
                'day_number' => $dayNumber,
                'theme' => "Day {$dayNumber} Highlights in {$destinationLabel}",
                'tip' => 'Check opening hours before heading out.',
                'items' => $items,
            ];
        }

        return $this->normalizePlan(
            rawPlan: [
                'title' => "{$totalDays}-Day {$destinationLabel} Smart Trip",
                'summary' => "A {$totalDays}-day {$travelStyle} itinerary for {$destinationLabel} tailored to your \${$budget} budget.",
                'days' => $rawDays,
            ],
            attractions: $attractions,
            destinationLabel: $destinationLabel,
            totalDays: $totalDays,
            budget: $budget,
            source: 'fallback',
        );
    }

    private function detectProvinceFromPrompt(?string $prompt): ?Province
    {
        if ($prompt === null || trim($prompt) === '') {
            return null;
        }

        $lowerPrompt = mb_strtolower($prompt);

        /** @var Collection<int, Province> $provinces */
        $provinces = Province::query()
            ->where('status', 'active')
            ->get();

        foreach ($provinces as $province) {
            if (str_contains($lowerPrompt, mb_strtolower($province->name))) {
                return $province;
            }
        }

        return null;
    }

    private function detectDaysFromPrompt(?string $prompt): ?int
    {
        if ($prompt === null || trim($prompt) === '') {
            return null;
        }

        if (preg_match('/(\d{1,2})\s*[-]?\s*days?/i', $prompt, $matches) === 1) {
            return min(max((int) $matches[1], 1), 14);
        }

        if (preg_match('/weekend/i', $prompt) === 1) {
            return 2;
        }

        if (preg_match('/week/i', $prompt) === 1) {
            return 7;
        }

        return null;
    }

    private function detectBudgetFromPrompt(?string $prompt): ?float
    {
        if ($prompt === null || trim($prompt) === '') {
            return null;
        }

        if (preg_match('/\$\s*(\d+(?:\.\d{1,2})?)/i', $prompt, $matches) === 1) {
            return (float) $matches[1];
        }

        if (preg_match('/(\d+(?:\.\d{1,2})?)\s*(?:usd|dollars?)/i', $prompt, $matches) === 1) {
            return (float) $matches[1];
        }

        return null;
    }
}
