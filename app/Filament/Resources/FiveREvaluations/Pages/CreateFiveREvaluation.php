<?php

namespace App\Filament\Resources\FiveREvaluations\Pages;

use App\Filament\Resources\FiveREvaluations\FiveREvaluationResource;
use App\Services\VisualBoard\FiveREvaluationService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateFiveREvaluation extends CreateRecord
{
    protected static string $resource = FiveREvaluationResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $score = app(FiveREvaluationService::class)->extractTotalScoreFromStorage(
            isset($data['evaluation_file']) ? (string) $data['evaluation_file'] : null
        );

        if ($score === null) {
            $data['total_score'] = 0;

            Notification::make()
                ->title('Nilai Total Tidak Terdeteksi di Excel')
                ->body('Label "Nilai Total" tidak ditemukan atau bernilai 0 pada berkas Excel. Skor sementara disimpan sebagai 0.')
                ->warning()
                ->send();
        } else {
            $data['total_score'] = $score;
        }

        return $data;
    }
}
