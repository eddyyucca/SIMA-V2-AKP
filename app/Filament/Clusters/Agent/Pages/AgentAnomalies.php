<?php

namespace App\Filament\Clusters\Agent\Pages;

use App\Filament\Clusters\Agent;
use App\Models\AssetAnomalyLog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/** Log anomali seluruh perangkat ber-agent (mulai, selesai, lama), bisa disaring dan diekspor CSV. */
class AgentAnomalies extends Page
{
    protected static ?string $cluster = Agent::class;
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;
    protected static ?string $navigationLabel = 'Log Anomali';
    protected static ?int $navigationSort = 5;
    protected static ?string $slug = 'log-anomali';
    protected string $view = 'filament.agent.anomalies';

    /** Hanya yang masih berlangsung (default) atau semua. */
    #[Url(as: 'tampil')]
    public string $show = 'open';

    #[Url(as: 'tingkat')]
    public ?string $level = null;

    public function getTitle(): string { return trans('agent.anomalies_title'); }
    public static function canAccess(): bool { return (bool) auth()->user()?->can('manage inventory'); }

    protected function getViewData(): array
    {
        $q = AssetAnomalyLog::query()->with('asset');
        if ($this->show !== 'all') {
            $q->open();
        }
        if (in_array($this->level, ['critical', 'warning', 'info'], true)) {
            $q->where('severity', $this->level);
        }

        return [
            'rows' => $q->orderByRaw("case severity when 'critical' then 0 when 'warning' then 1 else 2 end")->orderByDesc('detected_at')->limit(300)->get(),
            'kpi' => [
                'open' => AssetAnomalyLog::open()->count(),
                'critical' => AssetAnomalyLog::open()->where('severity', 'critical')->count(),
                'week' => AssetAnomalyLog::where('detected_at', '>=', now()->subDays(7))->count(),
                'uninstalled' => AssetAnomalyLog::where('code', 'agent_uninstalled')->where('detected_at', '>=', now()->subDays(30))->count(),
            ],
        ];
    }
}
