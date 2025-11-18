<?php

namespace App\Support\Crud\Traits;

use App\Services\Translation\TranslatableEntityDefinition;
use App\Services\Translation\TranslatableEntityRegistry;
use App\Services\Translation\TranslationStateManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

trait HandlesTranslations
{
    /** ex: CarMakeTranslation::class */
    protected ?string $translationModel = null;
    /** ex: ['name','description','content'] */
    protected array $translationFillable = [];
    /** ex: 'dacars_car_makes_id' */
    protected string $translationForeignKey = '';

    public function listTranslations(int $id)
    {
        abort_unless($this->translationModel, 404);
        $fk = $this->translationForeignKey;

        $rows = ($this->translationModel)::query()->where($fk, $id)->get();
        return response()->json($rows);
    }

    public function upsertTranslation(Request $r, int $id, string $lang)
    {
        abort_unless($this->translationModel, 404);
//        $this->authorize('update', $this->model);

        $rules = array_fill_keys($this->translationFillable, 'nullable|string');
        Validator::make($r->all(), $rules)->validate();

        $fk = $this->translationForeignKey;

        $row = ($this->translationModel)::query()->updateOrCreate(
            ['lang_code' => $lang, $fk => $id],
            array_intersect_key($r->all(), array_flip($this->translationFillable))
        );

        $this->markManualOverride($id, $lang);

        $this->cacheFlush();
        return response()->json($row);
    }

    public function deleteTranslation(int $id, string $lang)
    {
        abort_unless($this->translationModel, 404);
//        $this->authorize('update', $this->model);

        $fk = $this->translationForeignKey;

        ($this->translationModel)::query()
            ->where('lang_code', $lang)
            ->where($fk, $id)
            ->delete();

        $this->markManualOverride($id, $lang, false);

        $this->cacheFlush();
        return response()->json(['deleted' => true]);
    }

    private function markManualOverride(int $id, string $lang, bool $manual = true): void
    {
        if (! property_exists($this, 'model')) {
            return;
        }

        $modelClass = $this->model ?? null;

        if (! is_string($modelClass) || $modelClass === '') {
            return;
        }

        $definition = app(TranslatableEntityRegistry::class)->find($modelClass);

        if (! $definition instanceof TranslatableEntityDefinition) {
            return;
        }

        $stateManager = app(TranslationStateManager::class);

        if ($manual) {
            $stateManager->markManual($definition, $id, $lang);
        } else {
            $stateManager->clearManual($definition, $id, $lang);
        }
    }
}
