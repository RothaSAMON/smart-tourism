<?php

namespace App\Services\Ai;

use App\Http\Resources\AttractionResource;
use App\Models\Attraction;
use App\Models\Business;
use App\Models\Province;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class AiTripPlannerService
{
    /**
     * Generate a day-by-day trip plan using Google Gemini grounded in real database attractions.
     * When the user's request does not match available database attractions, Gemini responds directly
     * with `matched: false` instead of returning default fallback attractions.
     *
     * @param  array<int, string>  $interests
     * @return array{
     *     source: string,
     *     matched: bool,
     *     message: string,
     *     title: string,
     *     summary: string,
     *     total_days: int,
     *     budget: float,
     *     estimated_entrance_cost: float,
     *     days: array<int, array<string, mixed>>,
     *     flat_items: array<int, array{attraction_id: int, day_number: int, visit_order: int}>
     * }
     *
     * @throws RuntimeException When Gemini is not configured or the API request fails.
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
        $apiKey = (string) config('services.gemini.api_key', '');

        if ($apiKey === '') {
            throw new RuntimeException('Gemini AI is not configured. Please set GEMINI_API_KEY.');
        }

        $activeProvinces = Province::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        $resolvedProvince = $province ?? $this->detectProvinceFromPrompt($prompt, $activeProvinces);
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

        $businessesQuery = Business::query()
            ->where('status', 'active')
            ->limit(10);

        if ($resolvedProvince !== null) {
            $businessesQuery->where('province_id', $resolvedProvince->id);
        }

        $businesses = $businessesQuery->get(['name', 'category', 'address']);

        $aiPlan = $this->requestGeminiPlan(
            apiKey: $apiKey,
            destinationLabel: $destinationLabel,
            totalDays: $resolvedDays,
            budget: $resolvedBudget,
            interests: $interests,
            travelStyle: $travelStyle,
            notes: $notes,
            userPrompt: $prompt,
            activeProvinces: $activeProvinces,
            attractions: $attractions,
            businesses: $businesses,
        );

        if ($aiPlan === null) {
            throw new RuntimeException('AI trip planner is currently unavailable. Please try again shortly.');
        }

        $aiDays = isset($aiPlan['total_days']) ? min(max((int) $aiPlan['total_days'], 1), 14) : $resolvedDays;
        $aiBudget = isset($aiPlan['budget']) && is_numeric($aiPlan['budget']) && (float) $aiPlan['budget'] >= 0
            ? round((float) $aiPlan['budget'], 2)
            : $resolvedBudget;

        $finalDays = $totalDays ?? $aiDays;
        $finalBudget = $budget ?? $aiBudget;

        return $this->normalizePlan($aiPlan, $attractions, $destinationLabel, $finalDays, $finalBudget);
    }

    /**
     * Call Google Gemini REST API with structured JSON output.
     *
     * @param  array<int, string>  $interests
     * @param  Collection<int, Province>  $activeProvinces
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
        Collection $activeProvinces,
        Collection $attractions,
        Collection $businesses,
    ): ?array {
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
        $timeout = (int) config('services.gemini.timeout', 30);

        $prompt = $this->buildPrompt(
            destinationLabel: $destinationLabel,
            totalDays: $totalDays,
            budget: $budget,
            interests: $interests,
            travelStyle: $travelStyle,
            notes: $notes,
            userPrompt: $userPrompt,
            activeProvinces: $activeProvinces,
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
                        'temperature' => 0.0,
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
     * Build the grounded prompt containing real database attractions and provinces.
     *
     * @param  array<int, string>  $interests
     * @param  Collection<int, Province>  $activeProvinces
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
        Collection $activeProvinces,
        Collection $attractions,
        Collection $businesses,
    ): string {
        $provinceNames = $activeProvinces->pluck('name')->values()->all();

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
            'You are a friendly, helpful Cambodia Smart Tourism AI trip planner.',
        ];

        if ($userPrompt !== null && trim($userPrompt) !== '') {
            $lines[] = 'USER_REQUEST: '.trim($userPrompt);
            $lines[] = "Default values if not specified in USER_REQUEST: destination={$destinationLabel}, total_days={$totalDays}, budget=\${$budget} USD, style={$travelStyle} ({$stopsPerDay}).";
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
        $lines[] = '1. Decide whether USER_REQUEST matches ANY destination/attraction in AVAILABLE_ATTRACTIONS.';
        $lines[] = '2. Set matched=true whenever at least ONE attraction in AVAILABLE_ATTRACTIONS matches the requested Cambodia province or destination — EVEN IF there are fewer attractions than total_days or not every secondary interest (such as street food) has a dedicated attraction. Build the best itinerary using the matching attractions we have (fewer days is fine if there are fewer attractions, and mention local food/stay tips in `summary` and `tip`).';
        $lines[] = '3. ONLY set matched=false when: (a) the user asks for a destination outside Cambodia, (b) the requested province/place has ZERO matching attractions in AVAILABLE_ATTRACTIONS, or (c) the message is not a trip planning request. When matched=false, set days=[], and write a helpful response in `message` suggesting provinces from AVAILABLE_PROVINCES.';
        $lines[] = '4. When matched=true, use ONLY attraction_id values from AVAILABLE_ATTRACTIONS (never invent IDs), assign day_number between 1 and total_days with visit_order starting at 1 per day, and never repeat an attraction_id.';
        $lines[] = '5. Reply in the same language as USER_REQUEST when appropriate. Keep title concise, summary under 2 sentences, and each item note concise.';
        $lines[] = '';
        $lines[] = 'AVAILABLE_PROVINCES:';
        $lines[] = (string) json_encode($provinceNames, JSON_UNESCAPED_UNICODE);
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
                'matched' => ['type' => 'BOOLEAN'],
                'message' => ['type' => 'STRING'],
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
            'required' => ['matched', 'message', 'title', 'summary', 'total_days', 'budget', 'days'],
        ];
    }

    /**
     * Validate and normalize Gemini's response against real attractions.
     *
     * @param  array<string, mixed>  $rawPlan
     * @param  Collection<int, Attraction>  $attractions
     * @return array{
     *     source: string,
     *     matched: bool,
     *     message: string,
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
    ): array {
        $aiMatched = (bool) ($rawPlan['matched'] ?? false);
        $usedIds = [];
        $flatItems = [];
        $normalizedDays = [];
        $estimatedEntranceCost = 0.0;

        if ($aiMatched) {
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
        }

        $matched = $aiMatched && count($flatItems) > 0;

        $title = is_string($rawPlan['title'] ?? null) && trim($rawPlan['title']) !== ''
            ? mb_substr(trim($rawPlan['title']), 0, 255)
            : ($matched ? "{$totalDays}-Day {$destinationLabel} Trip" : 'Trip Assistant Response');

        $summary = is_string($rawPlan['summary'] ?? null) && trim($rawPlan['summary']) !== ''
            ? trim($rawPlan['summary'])
            : '';

        $message = is_string($rawPlan['message'] ?? null) && trim($rawPlan['message']) !== ''
            ? trim($rawPlan['message'])
            : ($summary !== '' ? $summary : ($matched
                ? 'Trip plan generated successfully.'
                : 'No matching attractions were found in our database for your request.'));

        return [
            'source' => 'gemini',
            'matched' => $matched,
            'message' => $message,
            'title' => $title,
            'summary' => $summary !== '' ? $summary : $message,
            'total_days' => $totalDays,
            'budget' => round($budget, 2),
            'estimated_entrance_cost' => round($estimatedEntranceCost, 2),
            'days' => $normalizedDays,
            'flat_items' => $flatItems,
        ];
    }

    /**
     * @param  Collection<int, Province>  $provinces
     */
    private function detectProvinceFromPrompt(?string $prompt, Collection $provinces): ?Province
    {
        if ($prompt === null || trim($prompt) === '') {
            return null;
        }

        $lowerPrompt = mb_strtolower($prompt);

        foreach ($provinces as $province) {
            if (str_contains($lowerPrompt, mb_strtolower($province->name))) {
                return $province;
            }

            if ($province->khmer_name && str_contains($lowerPrompt, mb_strtolower($province->khmer_name))) {
                return $province;
            }

            if ($province->capital && str_contains($lowerPrompt, mb_strtolower($province->capital))) {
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
