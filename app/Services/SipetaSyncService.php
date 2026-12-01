<?php

namespace App\Services;

use App\Http\Controllers\PublicHomeController;
use App\Http\Controllers\PublicPageController;
use App\Models\Document;
use App\Models\SatkerSetting;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class SipetaSyncService
{
    public function __construct(public SipetaViewService $viewService) {}

    /**
     * Sync all 14 SIPETA view categories across recent years into the local `documents` table.
     *
     * Preserves all manually uploaded admin documents (`external_source IS NULL`) untouched.
     *
     * @return array{created: int, updated: int, failed: int, scanned_endpoints: int}
     */
    public function sync(SatkerSetting $satker, int $yearsBack = 5, ?int $actorId = null): array
    {
        $baseUrl = $this->viewService->normalizeBaseUrl($satker->sipeta_base_url);
        if ($baseUrl === null) {
            return ['created' => 0, 'updated' => 0, 'failed' => 0, 'scanned_endpoints' => 0];
        }

        $currentYear = (int) date('Y');
        $safeYears = max(1, min(10, $yearsBack));
        $years = range($currentYear, $currentYear - $safeYears + 1);

        /** @var list<array{key: string, url: string, def: array{code: string, label: string, filter: string, collection: string, tag: string}, year: int, month: ?int, period_label: string}> $jobs */
        $jobs = [];

        foreach (SipetaViewService::REPORT_DEFINITIONS as $def) {
            foreach ($years as $year) {
                if ($def['filter'] === 'semester') {
                    foreach (['I', 'II'] as $sem) {
                        $url = $this->viewService->buildCariDataUrl($baseUrl, $def['code'], $year, null, $sem);
                        $jobs[] = [
                            'key' => "{$def['code']}_{$year}_S{$sem}",
                            'url' => $url,
                            'def' => $def,
                            'year' => $year,
                            'month' => $sem === 'I' ? 6 : 12,
                            'period_label' => "Semester {$sem}",
                        ];
                    }
                } elseif ($def['filter'] === 'month') {
                    // For monthly reports, check recent 2 years all months + older years December summary to stay polite
                    $monthsToCheck = $year >= ($currentYear - 1) ? range(1, 12) : [6, 12];
                    foreach ($monthsToCheck as $mNum) {
                        $mName = SipetaViewService::MONTHS[$mNum];
                        $url = $this->viewService->buildCariDataUrl($baseUrl, $def['code'], $year, $mName);
                        $jobs[] = [
                            'key' => "{$def['code']}_{$year}_M{$mNum}",
                            'url' => $url,
                            'def' => $def,
                            'year' => $year,
                            'month' => $mNum,
                            'period_label' => $mName,
                        ];
                    }
                } else {
                    $url = $this->viewService->buildCariDataUrl($baseUrl, $def['code'], $year);
                    $jobs[] = [
                        'key' => "{$def['code']}_{$year}",
                        'url' => $url,
                        'def' => $def,
                        'year' => $year,
                        'month' => null,
                        'period_label' => '',
                    ];
                }
            }
        }

        $created = 0;
        $updated = 0;
        $failed = 0;

        foreach (array_chunk($jobs, 6) as $chunk) {
            $responses = Http::pool(function (Pool $pool) use ($chunk): void {
                foreach ($chunk as $job) {
                    $pool->as($job['key'])
                        ->connectTimeout(3)
                        ->timeout(7)
                        ->withHeaders(['User-Agent' => 'SatkerCMS/1.2'])
                        ->get($job['url']);
                }
            });

            foreach ($chunk as $job) {
                $resp = $responses[$job['key']] ?? null;
                if (! $resp instanceof Response || ! $resp->successful()) {
                    $failed++;

                    continue;
                }

                try {
                    $parsed = $this->viewService->parseCariDataHtml($resp->body(), $baseUrl);
                    foreach ($parsed['items'] as $item) {
                        $extId = sha1(implode('|', [
                            $job['def']['code'],
                            (string) $job['year'],
                            (string) ($job['month'] ?? ''),
                            $item['url'],
                        ]));

                        $title = $this->composeDocumentTitle(
                            $job['def']['label'],
                            $item['title'],
                            $item['subtitle'],
                            $job['year'],
                            $job['period_label'],
                        );

                        $existing = Document::withTrashed()
                            ->where('external_source', 'sipeta')
                            ->where('external_id', $extId)
                            ->first();

                        $attrs = [
                            'collection_type' => $job['def']['collection'],
                            'title' => mb_substr($title, 0, 240),
                            'year' => $job['year'],
                            'month' => $job['month'],
                            'status_label' => $job['def']['tag'],
                            'external_url' => $item['url'],
                            'external_source' => 'sipeta',
                            'external_id' => $extId,
                            'metadata' => [
                                'sipeta_code' => $job['def']['code'],
                                'sipeta_heading' => $parsed['heading'],
                                'sipeta_raw_title' => $item['title'],
                                'sipeta_subtitle' => $item['subtitle'],
                                'synced_at' => now()->toIso8601String(),
                            ],
                            'is_published' => true,
                        ];

                        if ($existing !== null) {
                            if ($existing->trashed()) {
                                $existing->restore();
                            }
                            $existing->fill($attrs)->save();
                            $updated++;
                        } else {
                            Document::query()->create([
                                ...$attrs,
                                'created_by' => $actorId,
                            ]);
                            $created++;
                        }
                    }
                } catch (Throwable) {
                    $failed++;
                }
            }
        }

        $satker->sipeta_last_synced_at = now();
        $satker->save();

        PublicHomeController::flushCache();
        PublicPageController::flushCache();

        return [
            'created' => $created,
            'updated' => $updated,
            'failed' => $failed,
            'scanned_endpoints' => count($jobs),
        ];
    }

    private function composeDocumentTitle(
        string $reportLabel,
        string $itemTitle,
        string $itemSubtitle,
        int $year,
        string $periodLabel
    ): string {
        $cleanItem = trim($itemTitle);
        $base = stripos($cleanItem, $reportLabel) !== false
            ? $cleanItem
            : "{$reportLabel} - {$cleanItem}";

        if ($itemSubtitle !== '' && stripos($base, $itemSubtitle) === false) {
            $base .= " ({$itemSubtitle})";
        }

        if ($periodLabel !== '' && stripos($base, $periodLabel) === false) {
            $base .= " · {$periodLabel}";
        }

        if (! str_contains($base, (string) $year)) {
            $base .= " Tahun {$year}";
        }

        return $base;
    }
}
