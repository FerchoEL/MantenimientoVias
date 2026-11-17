<?php

namespace App\Filament\Resources\Tracks\Pages;

use App\Filament\Resources\Tracks\TrackResource;
use App\Models\Track;
use App\TrackSketchStorage;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class EditTrack extends EditRecord
{
    protected static string $resource = TrackResource::class;

    protected ?bool $hasDatabaseTransactions = false;

    private ?UploadedFile $sketchUpload = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->sketchUpload = null;
        $upload = $data['sketch_upload'] ?? null;

        if ($upload instanceof UploadedFile) {
            app(TrackSketchStorage::class)->validate($upload);
            $this->sketchUpload = $upload;
        }

        unset($data['sketch_upload']);

        return $data;
    }

    protected function afterSave(): void
    {
        if ($this->sketchUpload === null) {
            return;
        }

        try {
            /** @var Track $storedTrack */
            $storedTrack = app(TrackSketchStorage::class)->replace($this->record, $this->sketchUpload);
            $this->record = $storedTrack;
            $this->refreshFormData(['sketch_upload']);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('track_sketch.page_failed', ['page' => static::class, 'exception_class' => $exception::class]);
            throw ValidationException::withMessages([
                'data.sketch_upload' => 'No fue posible guardar el croquis. Inténtelo nuevamente.',
            ]);
        }
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewSketch')
                ->label('Ver croquis')
                ->url(fn (): string => route('tracks.sketch.show', $this->record))
                ->openUrlInNewTab()
                ->authorize(fn (): bool => auth()->user()->can('view', $this->record))
                ->visible(fn (): bool => filled($this->record->sketch_disk) && filled($this->record->sketch_path)),
        ];
    }
}
