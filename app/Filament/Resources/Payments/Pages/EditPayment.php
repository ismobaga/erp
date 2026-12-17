<?php

namespace App\Filament\Resources\Payments\Pages;

use App\Actions\ApplyPaymentAction;
use App\Filament\Resources\Payments\PaymentResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class EditPayment extends EditRecord
{
    protected static string $resource = PaymentResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Modifier le paiement';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportPdf')
                ->label('Reçu PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->url(fn (): string => route('payments.pdf', ['payment' => $this->getRecord(), 'download' => 1])),
            DeleteAction::make(),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Enregistrer les modifications');
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->fill($data);

        app(ApplyPaymentAction::class)->execute($record);

        return $record;
    }
}
