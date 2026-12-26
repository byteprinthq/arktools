<?php

declare(strict_types=1);

namespace ToolsforARK;

use Pterodactyl\Facades\Extensions;
use Throwable;

/** Once a day: old files of wipes beyond what the owner keeps are deleted, and old lines of the history. */
final class Tidy
{
    public static function all(float $until = INF): void
    {
        $copies = max(1, (int) (Extensions::settings('arktools')->get('copies') ?? 3));
        $days = max(1, (int) (Extensions::settings('arktools')->get('days') ?? 30));
        // Read one after the other: a wipe holds the names of all files it moved.
        $kept = [];
        foreach (Job::query()->whereIn('status', ['done', 'failed', 'cancelled'])->whereIn('kind', ['wipe', 'back'])->latest('id')->cursor() as $job) {
            if (isset($job->data['kept'])) {
                $kept[$job->server_id][] = [$job->id, $job->updated_at->lt(now()->subDays($days))];
            }
        }
        foreach ($kept as $jobs) {
            foreach ($jobs as $place => [$id, $old]) {
                if (microtime(true) > $until) {
                    break 2;
                }
                if ($place >= $copies || $old) {
                    try {
                        $job = Job::query()->findOrFail($id);
                        $node = $job->server()?->node_id;
                        if ($node !== null && Round::leftOut($node)) {
                            continue;
                        }
                        self::forget($job);
                    } catch (Throwable $problem) {
                        if (isset($node) && Round::noAnswer($problem)) {
                            Round::leaveOut($node);
                        }
                        report($problem);
                    }
                }
            }
        }
        Job::query()->whereIn('status', ['done', 'failed', 'cancelled'])->where('updated_at', '<', now()->subDays(90))->where('data', 'not like', '%"kept":%')->delete();
    }

    public static function forget(Job $job): void
    {
        $server = $job->server();
        if ($server !== null && preg_match('~^'.preg_quote(ServerFiles::OURS, '~').'/\d+$~', (string) ($job->data['kept'] ?? '')) === 1) {
            $files = new ServerFiles($server);
            if (isset($files->in(ServerFiles::OURS)[basename($job->data['kept'])])) {
                $files->remove($job->data['kept']);
            }
        }
        $job->data = array_diff_key($job->data, ['kept' => 0]);
        $job->save();
    }
}
