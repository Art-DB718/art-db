<?php

namespace App\Filament\Resources\ArtistResource\Pages;

use App\Filament\Resources\ArtistResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditArtist extends EditRecord
{
    protected static string $resource = ArtistResource::class;

    /**
     * Artists imported from artgalleria carry `previous_exhibitions` as a
     * plain list of text lines ("2019 – Title, Venue"), not the structured
     * rows the Repeater expects. Unconverted, the form shows blank rows and
     * Save either fails validation or wipes the lines. Map each line to a
     * row (year parsed out when present, whole line kept as the title) so
     * the profile is editable and the first save stores the new shape.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $rows = $data['previous_exhibitions'] ?? null;

        if (is_array($rows)) {
            $data['previous_exhibitions'] = collect($rows)
                ->map(function ($row) {
                    if (! is_string($row)) {
                        return $row;
                    }
                    $line = trim($row);
                    if ($line === '') {
                        return null;
                    }
                    preg_match('/\b(?:19|20)\d{2}\b/', $line, $m);

                    return [
                        'year'    => $m ? (int) $m[0] : null,
                        'type'    => null,
                        'title'   => $line,
                        'venue'   => null,
                        'city'    => null,
                        'country' => null,
                        'url'     => null,
                    ];
                })
                ->filter()
                ->values()
                ->all();
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
            Actions\ForceDeleteAction::make(),
            Actions\RestoreAction::make(),
        ];
    }
}
