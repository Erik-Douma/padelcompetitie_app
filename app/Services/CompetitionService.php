<?php

namespace App\Services;

use App\Models\Competition;
use App\Models\NotificationMessage;
use App\Models\User;
use App\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Er is hooguit één actieve competitie. Archiveren laat teamnaam en
 * wedstrijdprogramma ongewijzigd; het stopt alleen herinneringen en wijzigingen.
 */
class CompetitionService
{
    public function __construct(private Audit $audit) {}

    public function create(User $captain, array $data, bool $activate): Competition
    {
        Guards::captain($captain);

        return DB::transaction(function () use ($captain, $data, $activate) {
            if ($activate) {
                $this->archiveCurrent($captain);
            }
            $competition = new Competition($this->normalize($data));
            $competition->status = $activate ? 'active' : 'archived';
            $competition->archived_at = $activate ? null : now();
            $competition->save();

            $this->audit->log($captain, 'competition.created', "Competitie aangemaakt: {$competition->label()} – team {$competition->team_name}"
                .($activate ? ' (actief)' : ''));

            return $competition;
        });
    }

    public function update(User $captain, Competition $competition, array $data): void
    {
        Guards::captain($captain);
        $competition->update($this->normalize($data));
        $this->audit->log($captain, 'competition.updated', "Competitie gewijzigd: {$competition->label()}");
    }

    public function archive(User $captain, Competition $competition): void
    {
        Guards::captain($captain);
        if (! $competition->isActive()) {
            throw new RuleViolation('Deze competitie is al gearchiveerd.');
        }
        DB::transaction(fn () => $this->archiveCompetition($captain, $competition));
    }

    /** Activeert een (eerder gearchiveerde) competitie; de huidige wordt gearchiveerd. */
    public function activate(User $captain, Competition $competition): void
    {
        Guards::captain($captain);
        if ($competition->isActive()) {
            return;
        }
        DB::transaction(function () use ($captain, $competition) {
            $this->archiveCurrent($captain);
            $competition->forceFill(['status' => 'active', 'archived_at' => null])->save();
            $this->audit->log($captain, 'competition.activated', "Competitie geactiveerd: {$competition->label()}");
        });
    }

    private function archiveCurrent(User $captain): void
    {
        if ($current = Competition::current()) {
            $this->archiveCompetition($captain, $current);
        }
    }

    private function archiveCompetition(User $captain, Competition $competition): void
    {
        $competition->forceFill(['status' => 'archived', 'archived_at' => now()])->save();

        NotificationMessage::query()->where('status', 'pending')
            ->whereIn('fixture_id', $competition->fixtures()->select('id'))
            ->update(['status' => 'cancelled', 'cancel_reason' => 'competitie gearchiveerd']);

        $this->audit->log($captain, 'competition.archived', "Competitie gearchiveerd: {$competition->label()}");
    }

    private function normalize(array $data): array
    {
        foreach (['knltb_league_id', 'knltb_team_id', 'knltb_url'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = is_string($data[$key]) && trim($data[$key]) !== '' ? trim($data[$key]) : null;
            }
        }

        return $data;
    }
}
