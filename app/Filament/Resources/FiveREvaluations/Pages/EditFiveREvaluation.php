<?php

namespace App\Filament\Resources\FiveREvaluations\Pages;

use App\Filament\Resources\FiveREvaluations\FiveREvaluationResource;
use App\Services\VisualBoard\FiveREvaluationService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditFiveREvaluation extends EditRecord
{
    protected static string $resource = FiveREvaluationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (isset($data['evaluation_file'])) {
            $score = app(FiveREvaluationService::class)->extractTotalScoreFromStorage(
                (string) $data['evaluation_file']
            );

            if ($score !== null) {
                $data['total_score'] = $score;
            } else {
                Notification::make()
                    ->title('Nilai Total Tidak Terdeteksi di Excel')
                    ->body('Label "Nilai Total" tidak ditemukan pada berkas Excel baru. Skor sebelumnya dipertahankan.')
                    ->warning()
                    ->send();
            }
        }

        return $data;
    }
}
