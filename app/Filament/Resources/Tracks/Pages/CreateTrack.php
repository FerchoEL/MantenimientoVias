<?php

namespace App\Filament\Resources\Tracks\Pages;

use App\Filament\Resources\Tracks\TrackResource;
use App\Models\Track;
use App\TrackSketchStorage;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateTrack extends CreateRecord
{
    protected static string $resource = TrackResource::class;

    protected ?bool $hasDatabaseTransactions = false;

    private ?UploadedFile $sketchUpload = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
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

    protected function getRedirectUrl(): string
    {
        return TrackResource::getUrl('edit', ['record' => $this->record]);
    }

    protected function afterCreate(): void
    {
        if ($this->sketchUpload === null) {
            return;
        }

        try {
            /** @var Track $storedTrack */
            $storedTrack = app(TrackSketchStorage::class)->replace($this->record, $this->sketchUpload);
            $this->record = $storedTrack;
        } catch (ValidationException $exception) {
            $this->compensateCreation();

            throw $exception;
        } catch (Throwable $exception) {
            Log::error('track_sketch.page_failed', ['page' => static::class, 'exception_class' => $exception::class]);
            $this->compensateCreation();

            throw ValidationException::withMessages([
                'data.sketch_upload' => 'No fue posible guardar el croquis. La vía no fue registrada.',
            ]);
        }
    }

    private function compensateCreation(): void
    {
        try {
            app(TrackSketchStorage::class)->discardUnfinishedTrack($this->record);
        } catch (Throwable $exception) {
            Log::error('track_sketch.compensation_failed', ['track_id' => $this->record->getKey(), 'exception_class' => $exception::class]);
            Notification::make()->danger()->title('La vía fue registrada, pero el croquis no se completó. Revise la vía antes de reintentar.')->send();
            $this->redirect($this->getRedirectUrl());
            throw new Halt;
        }

        $this->record = null;
        $this->form->model(Track::class);
    }
}
