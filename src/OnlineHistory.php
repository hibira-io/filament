<?php

namespace Hibira\Filament;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many people had each panel open over time: one sample every few
 * minutes from the online channel's member count, kept for a set number
 * of days.
 */
class OnlineHistory
{
    public const TABLE = 'hibira_online_samples';

    /** Chart ranges: [length in hours, bucket size in minutes, label format]. */
    public const RANGES = [
        '24h' => [24, 30, 'H:i'],
        '7d' => [24 * 7, 180, 'M j H:i'],
        '30d' => [24 * 30, 24 * 60, 'M j'],
    ];

    /** Members in the panel's online channel right now, from Hibira. */
    public static function currentCount(string $panelId): int
    {
        $info = app('hibira')->get('/channels/presence-'.Presence::onlineChannel($panelId), ['info' => 'user_count'], true);

        return (int) ($info['user_count'] ?? 0);
    }

    public static function record(string $panelId, int $count, ?Carbon $at = null): void
    {
        DB::table(self::TABLE)->insert([
            'panel' => $panelId,
            'count' => $count,
            'sampled_at' => $at ?? now(),
        ]);
    }

    public static function prune(string $panelId, int $days): int
    {
        return DB::table(self::TABLE)
            ->where('panel', $panelId)
            ->where('sampled_at', '<', now()->subDays($days))
            ->delete();
    }

    public static function tableExists(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /**
     * The highest count in each bucket of a range, oldest first. Buckets
     * with no sample are null, so a stopped scheduler shows as a gap
     * rather than as nobody online.
     *
     * @return array{labels: list<string>, data: list<int|null>, peak: int, latest: int|null}
     */
    public static function series(string $panelId, string $range, ?Carbon $now = null): array
    {
        [$hours, $bucketMinutes, $format] = self::RANGES[$range] ?? self::RANGES['24h'];
        $bucketSeconds = $bucketMinutes * 60;

        $now = ($now ?? now())->copy();
        $end = intdiv($now->getTimestamp(), $bucketSeconds) * $bucketSeconds + $bucketSeconds;
        $start = $end - $hours * 3600;

        $samples = DB::table(self::TABLE)
            ->where('panel', $panelId)
            ->where('sampled_at', '>=', Carbon::createFromTimestamp($start, $now->getTimezone()))
            ->where('sampled_at', '<', Carbon::createFromTimestamp($end, $now->getTimezone()))
            ->orderBy('sampled_at')
            ->get(['count', 'sampled_at']);

        $peaks = [];
        $latest = null;
        foreach ($samples as $sample) {
            $at = Carbon::parse($sample->sampled_at, $now->getTimezone())->getTimestamp();
            $bucket = intdiv($at - $start, $bucketSeconds);
            $peaks[$bucket] = max($peaks[$bucket] ?? 0, (int) $sample->count);
            $latest = (int) $sample->count;
        }

        $labels = [];
        $data = [];
        for ($bucket = 0, $buckets = intdiv($end - $start, $bucketSeconds); $bucket < $buckets; $bucket++) {
            $labels[] = Carbon::createFromTimestamp($start + $bucket * $bucketSeconds, $now->getTimezone())->translatedFormat($format);
            $data[] = $peaks[$bucket] ?? null;
        }

        return [
            'labels' => $labels,
            'data' => $data,
            'peak' => $peaks === [] ? 0 : max($peaks),
            'latest' => $latest,
        ];
    }
}
