<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;

/** What the pages that change something have in common. */
trait Act
{
    use Guards;

    /** @return array<string, mixed>|null the warnings before a restart; null: no restart asked for */
    private function restart(Request $request): ?array
    {
        $sent = $request->validate([
            'restart' => ['nullable', 'array'],
            'restart.minutes' => ['nullable', 'array', 'list', 'max:6'],
            'restart.minutes.*' => ['integer', 'distinct', 'in:1,2,5,10,15,30,60'],
            'restart.message' => ['nullable', 'string', 'max:200'],
        ]);
        if (! is_array($sent['restart'] ?? null)) {
            return null;
        }
        $minutes = array_map(intval(...), $sent['restart']['minutes'] ?? []);
        rsort($minutes);

        return ['minutes' => $minutes, 'message' => Console::line((string) ($sent['restart']['message'] ?? ''))];
    }

    private const array RUNNING = ['control.stop', 'control.start', 'control.console'];

    private const array WRITES = ['file.read', 'file.read-content', 'file.create', 'file.update'];

    /**
     * Makes a change. Without a restart it is written now; with one, or when the server is off, it goes the way of a job.
     *
     * @param list<array<string, mixed>> $do
     * @param array<string, mixed>|null $restart
     * @param bool $files whether a file the game writes itself is changed, which only works while the server is off
     */
    private function change(Request $request, Server $server, string $ours, string $kind, array $do, ?array $restart, bool $files, array $about = [], array $more = []): ?Job
    {
        $state = (new Console($server))->state();
        $running = $state !== 'offline';
        $rights = ["ext.arktools.$ours", ...($files ? self::WRITES : []), ...($running && $restart !== null ? self::RUNNING : [])];
        foreach ($rights as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
        if ($running && $restart === null) {
            throw_if($files, new Refused('restart_needed', 409));
            throw_if(Job::running($server) !== null, Refused::class, 'working');
            $this->now($request, $server, $do);
            $this->log($server, $kind, $about);

            return null;
        }

        return Jobs::begin($server, $request->user(), $kind, ['do' => $do, 'rights' => $rights, 'about' => $about] + ($restart ?? []) + $more);
    }

    /** @param list<array<string, mixed>> $do only variables of the egg */
    private function now(Request $request, Server $server, array $do): void
    {
        foreach ($do as $one) {
            if ($one['type'] === 'var') {
                Place::write($server, $one['what'], $one['value'], $request->user());
            } elseif ($one['type'] === 'flag') {
                $line = Place::value($server, 'args');
                $new = Place::flag($line, $one['name'], $one['value'], $one['bare'] ?? false);
                $new === $line || Place::write($server, 'args', $new, $request->user());
            }
            State::changed($server);
        }
    }

    private function answer(Server $server, ?Job $job, array $more = []): JsonResponse
    {
        if ($job?->status === 'failed') {
            throw new Refused((string) $job->note);
        }

        return new JsonResponse(['job' => $job?->shown()] + $more);
    }

    private function text(Server $server, string $path): ?string
    {
        return (new ServerFiles($server))->text($path, 5_000_000);
    }
}
