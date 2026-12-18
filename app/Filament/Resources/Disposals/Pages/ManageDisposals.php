<?php

namespace App\Filament\Resources\Disposals\Pages;

use App\Filament\Resources\Disposals\DisposalResource;
use App\Services\DisposalService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageDisposals extends ManageRecords
{
    protected static string $resource = DisposalResource::class;

    /** Tab status: Menunggu menampilkan jumlah pengajuan yang perlu diputuskan. */
    public function getTabs(): array
    {
        $counts = \App\Models\Disposal::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $tabs = ['all' => Tab::make('Semua')->badge($counts->sum() ?: null)];
        foreach (DisposalResource::STATUS as $key => $label) {
            $tabs[$key] = Tab::make($label)->modifyQueryUsing(fn (Builder $query) => $query->where('status', $key))
                ->badge(($counts[$key] ?? 0) ?: null)->badgeColor(['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'][$key]);
        }
        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Ajukan Scrap')->modalHeading('Ajukan Scrap')->using(function (array $data, \Filament\Actions\Action $action) {
                try {
                    return app(DisposalService::class)->request($data['asset_id'], $data['reason'], $data['document'] ?? null, $data['document_name'] ?? null);
                } catch (\InvalidArgumentException $e) {
                    \Filament\Notifications\Notification::make()->title('Gagal mengajukan scrap')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }
            }),
        ];
    }
}
