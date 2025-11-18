<?php

namespace App\Services\Cars;

use App\Models\Car;
use App\Support\OpenAi\OpenAiConfigurator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Laravel\Facades\OpenAI;
use Throwable;

class CarContentGenerator
{
    /**
     * Generate Romanian marketing content for the given car.
     *
     * @param  array<int, string>  $examples
     */
    public function generate(Car $car, array $examples = []): ?string
    {
        $timeout = (int) config('services.openai.timeout', 60);
        $apiKey = OpenAiConfigurator::ensureConfigured($timeout);
        if ($apiKey === null) {
            return null;
        }

        $model = (string) config('services.openai.car_content_model', config('services.openai.translation_model', 'gpt-4o-mini'));

        $prompt = $this->buildPrompt($car, $examples);

        try {
            $response = OpenAI::chat()->create([
                'model' => $model,
                'temperature' => 0.7,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'You are an experienced Romanian automotive copywriter. '
                            .'Write engaging rental car descriptions using friendly marketing language.'
                            .'Return valid JSON according to the requested schema.',
                    ],
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);

            $content = Arr::get($response->toArray(), 'choices.0.message.content');
            if (! is_string($content) || trim($content) === '') {
                Log::warning('OpenAI car content generation returned empty content', [
                    'car_id' => $car->id,
                ]);

                return null;
            }

            $decoded = json_decode($content, true);
            if (! is_array($decoded)) {
                Log::warning('OpenAI car content generation returned invalid JSON', [
                    'car_id' => $car->id,
                    'content' => $content,
                ]);

                return null;
            }

            $html = $decoded['content'] ?? null;
            if (! is_string($html)) {
                return null;
            }

            $html = trim($html);

            return $html === '' ? null : $html;
        } catch (ErrorException $exception) {
            Log::warning('OpenAI car content generation failed', [
                'car_id' => $car->id,
                'status' => $exception->getStatusCode(),
                'error' => $exception->getErrorMessage(),
                'error_type' => $exception->getErrorType(),
                'error_code' => $exception->getErrorCode(),
            ]);

            return null;
        } catch (Throwable $e) {
            Log::error('OpenAI car content generation exception', [
                'message' => $e->getMessage(),
                'car_id' => $car->id,
            ]);

            return null;
        }
    }

    /**
     * @param  array<int, string>  $examples
     */
    private function buildPrompt(Car $car, array $examples = []): string
    {
        $details = [
            'name' => $car->name,
            'description' => $car->description,
            'year' => $car->year,
            'make' => optional($car->make)->name,
            'type' => optional($car->type)->name,
            'transmission' => optional($car->transmission)->name,
            'fuel' => optional($car->fuel)->name,
            'seats' => $car->number_of_seats,
            'doors' => $car->number_of_doors,
            'primary_category' => optional($car->primaryCategory())->name,
            'categories' => $car->relationLoaded('categories') ? $car->categories->pluck('name')->all() : [],
            'colors' => $car->relationLoaded('colors') ? $car->colors->pluck('name')->all() : [],
        ];

        $detailsJson = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $prompt = Str::of("Creează un conținut promoțional în limba română pentru o mașină de închiriat. \n")
            ->append('Respectă structura și lungimea generală a exemplelor oferite (introdu un titlu, 1-2 paragrafe și o listă scurtă de beneficii). ')
            ->append('Conținutul trebuie să fie în format HTML și să pună în valoare dotările și avantajele pentru clienți. ')
            ->append('Folosește un ton prietenos și profesional, fără a inventa specificații inexistente. ')
            ->append('Returnează un obiect JSON cu o singură proprietate string numită "content" care conține HTML-ul rezultat. ')
            ->append("Nu traduce numele modelelor sau mărcilor.\n\n")
            ->append("Datele mașinii sunt:\n```json\n$detailsJson\n```\n");

        if (! empty($examples)) {
            $examples = array_values(array_filter(array_map(static fn ($example) => trim((string) $example), $examples)));
            if (! empty($examples)) {
                $prompt = $prompt
                    ->append("\nExemple de conținut existent pentru inspirație (păstrează aproximativ aceeași structură și lungime):\n")
                    ->append(collect($examples)->map(function ($example, $index) {
                        $index += 1;

                        return "Exemplul $index:\n".Str::of($example)->stripTags()->trim();
                    })->implode("\n\n"))
                    ->append("\n");
            }
        }

        return $prompt->toString();
    }
}
