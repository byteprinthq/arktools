<?php

declare(strict_types=1);

namespace ToolsforARK;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * warn, save, stop, act, start. Every step can run again without harm. Nothing is deleted here: a wipe moves files into a folder of ours.
 */
final class Steps
{
    private const int STOP = 600;

    private const int AWAY = 1800;

    private Server $server;

    private Console $console;

    public function __construct(private readonly SendsServerPower $power) {}

    /** @return int seconds to wait before the next step */
    public function run(Job $job): int
    {
        $server = $job->server();
        if ($server === null) {
            $this->end($job, 'failed', 'gone');

            return 0;
        }
        $this->server = $server;
        $this->console = new Console($server);
        // In the worker nobody is signed in: the log names who asked. In a request the person who is there stays.
        $user = $job->user();
        $borrowed = ! Auth::check() && $user !== null;
        if ($borrowed) {
            Auth::setUser($user);
        }
        try {
            throw_if($server->isSuspended() || $server->transfer !== null || $server->status !== null, Refused::class, 'busy');
            // The second look only reads: what is written stays written, whoever may do what by then.
            if (in_array($job->step, ['warn', 'save', 'stop', 'act'], true) && ! isset($job->data['check'])) {
                foreach ($job->data['rights'] ?? [] as $right) {
                    throw_if($user === null || ! $user->can($right, $server), Refused::class, 'rights');
                }
            }
            $wait = $this->{$job->step}($job);
            $this->remember($job, ['away' => null]);

            return $wait;
        } catch (Refused $problem) {
            $this->fail($job, $problem->getMessage());
        } catch (DaemonConnectionException $problem) {
            $since = $job->data['away'] ?? time();
            $this->remember($job, ['away' => $since]);
            if (time() - $since < self::AWAY) {
                return 20;
            }
            $this->fail($job, 'node');
        } catch (Throwable $problem) {
            report($problem);
            $this->fail($job, 'trouble');
        } finally {
            $borrowed && Auth::forgetGuards();
        }

        return 0;
    }

    /** The work on it died three times: it is not given out again. */
    public function abandon(Job $job): void
    {
        $server = $job->server();
        if ($server === null) {
            $this->end($job, 'failed', 'gone');

            return;
        }
        $this->server = $server;
        $this->console = new Console($server);
        $job->data = array_diff_key($job->data, ['tried' => 0]);
        $this->fail($job, 'trouble');
    }

    /** Messages in the game at the minutes chosen, then on. */
    private function warn(Job $job): int
    {
        if ($this->console->state() === 'offline') {
            return $this->to($job, 'act');
        }
        $minutes = $job->data['minutes'] ?? [];
        if ($minutes === []) {
            return $this->to($job, 'save');
        }
        $from = $job->data['from'] ?? time();
        $this->remember($job, ['from' => $from]);
        $zero = $from + max($minutes) * 60;
        $said = $job->data['warned'] ?? [];
        foreach ($minutes as $before) {
            if (! in_array($before, $said, true) && time() >= $zero - $before * 60) {
                // A message that is very late would say the wrong time.
                // An event made while the server was off brought no words of its own.
                $words = trim((string) ($job->data['message'] ?? '')) ?: Game::words($job->user(), 'restart.first');
                time() - ($zero - $before * 60) < 90 && $this->console->tell(str_replace('{minutes}', (string) $before, $words));
                $said[] = $before;
                $this->remember($job, ['warned' => $said]);
            }
        }

        return time() >= $zero ? $this->to($job, 'save') : max(2, min(15, $zero - time()));
    }

    private function save(Job $job): int
    {
        if ($this->console->state() === 'offline') {
            return $this->to($job, 'act');
        }
        if (! isset($job->data['saved'])) {
            $this->console->say('SaveWorld');
            $this->remember($job, ['saved' => time()]);

            return 8;
        }

        return $this->to($job, 'stop');
    }

    private function stop(Job $job): int
    {
        if ($this->console->state() === 'offline') {
            return $this->to($job, 'act');
        }
        if (! isset($job->data['stopping'])) {
            $this->power->send($this->server, 'stop');
            $this->remember($job, ['stopping' => time()]);
        }
        // Never a kill: a world half written is lost.
        throw_if(time() - $job->data['stopping'] > self::STOP, Refused::class, 'stubborn');

        return 3;
    }

    private function act(Job $job): int
    {
        if (Cache::pull('arktools:halt:'.$job->id)) {
            return $this->halt($job);
        }
        // The second look after writing while off: nothing is written again, a newer change may be there by now.
        if (isset($job->data['check'])) {
            throw_if($this->console->state() !== 'offline', Refused::class, 'running');

            return $this->end($job, 'done');
        }
        // Files the game has open are only changed while it is off.
        if ($job->data['off'] ?? true) {
            throw_if($this->console->state() !== 'offline', Refused::class, 'running');
        }
        $files = new ServerFiles($this->server);
        $user = $job->user();
        if (($job->data['end'] ?? null) !== null) {
            $this->captureForEnd($job, $files);
        }
        $texts = [];
        $moves = null;
        $wrote = false;
        foreach ($job->data['do'] ?? [] as $do) {
            if ($do['type'] === 'ini') {
                $path = Place::ini($this->server, $do['which']);
                $texts[$path] ??= (string) $files->text($path, 5_000_000);
                if (array_key_exists('only', $do) && ! Ini::same(Ini::get($texts[$path], $do['section'], $do['key']), $do['only'])) {
                    continue; // Somebody changed it meanwhile; theirs stays.
                }
                $texts[$path] = Ini::set($texts[$path], $do['section'], $do['key'], $do['value']);
            } elseif ($do['type'] === 'var') {
                Place::write($this->server, $do['what'], $do['value'], $user);
                State::changed($this->server);
            } elseif ($do['type'] === 'flag') {
                $line = Place::value($this->server, 'args');
                $new = Place::flag($line, $do['name'], $do['value'], $do['bare'] ?? false);
                if ($new !== $line) {
                    Place::write($this->server, 'args', $new, $user);
                    State::changed($this->server);
                }
            } elseif ($do['type'] === 'wipe') {
                $moves = $this->wipeMoves($job, $files, $do);
            } elseif ($do['type'] === 'back') {
                $moves = $this->backMoves($job, $files, $do);
            }
        }
        foreach ($texts as $path => $text) {
            if ($text !== (string) $files->text($path, 5_000_000)) {
                $files->folder(dirname($path));
                $files->write($path, $text);
                State::changed($this->server);
                $wrote = true;
            }
        }
        if ($moves !== null && ($wait = $this->moveSome($job, $files, $moves)) !== null) {
            return $wait;
        }
        // A server that was just told to start still says "off" for some seconds, and the game writes its own file over ours when it
        // stops. So a written file is looked at once more, a little later.
        if ($wrote && ($job->data['off'] ?? true) && ! ($job->data['start'] ?? false)) {
            $this->remember($job, ['check' => time()]);

            return 8;
        }

        return ($job->data['start'] ?? false) ? $this->to($job, 'start') : $this->end($job, 'done');
    }

    /** As many as fit into one step. @return int|null seconds to wait when there is more, null when all are moved or it is over */
    private function moveSome(Job $job, ServerFiles $files, array $moves): ?int
    {
        $start = $told = microtime(true);
        $halted = false;
        $at = (new Saves($this->server, $files))->move($moves, (int) ($job->data['at'] ?? 0), function (int $at) use ($job, $start, &$told, &$halted): bool {
            // The list is long: it is not written down again after every fifty.
            if (microtime(true) - $told > 3) {
                $told = microtime(true);
                $this->remember($job, ['at' => $at]);
            }
            $halted = (bool) Cache::pull('arktools:halt:'.$job->id);

            return ! $halted && microtime(true) - $start < 25;
        });
        $this->remember($job, ['at' => $at]);
        if ($at >= count($moves)) {
            return null;
        }
        if ($halted) {
            $this->halt($job);

            return 0;
        }

        return 1;
    }

    /** Stopped by the person: what moved stays where it is and can come back. */
    private function halt(Job $job): int
    {
        $this->settle($job);
        $job->status = 'cancelled';
        $job->note = 'stopped';
        $job->save();

        return 0;
    }

    /** After moving stopped half way: what can be put back from here. */
    private function settle(Job $job): void
    {
        if (! isset($job->data['moves'])) {
            return;
        }
        $data = $job->data;
        if (isset($data['undo'])) {
            $data = ['moves' => $data['undo']] + array_diff_key($data, ['undo' => 0]);
        }
        // Nothing in our folder: there is nothing to go back to. When the node cannot say, the way back stays.
        if (isset($data['kept']) && rescue(fn (): bool => ! (new ServerFiles($this->server))->has((string) $data['kept']), false, false)) {
            unset($data['kept']);
        }
        $job->data = $data;
    }

    private function start(Job $job): int
    {
        if (! isset($job->data['starting'])) {
            $this->power->send($this->server, 'start');
            $this->remember($job, ['starting' => time()]);

            return 3;
        }
        // A busy node says "offline" for a while after it was told to start. Until it moves, nothing else may take the server for one that is off.
        if (time() - $job->data['starting'] < 60 && rescue(fn (): string => $this->console->state(), 'offline', false) === 'offline') {
            return 3;
        }

        return $this->end($job, 'done');
    }

    /** What the values are now, kept in the job that turns the event back. Read after the stop: the game writes its file when it stops. */
    private function captureForEnd(Job $job, ServerFiles $files): void
    {
        $end = Job::query()->find($job->data['end']);
        if ($end === null || isset($end->data['captured'])) {
            return;
        }
        $back = [];
        foreach ($job->data['do'] as $do) {
            if ($do['type'] === 'ini') {
                $before = Ini::get((string) $files->text(Place::ini($this->server, $do['which']), 5_000_000), $do['section'], $do['key']);
                $back[] = ['value' => $before, 'only' => $do['value']] + $do;
            }
        }
        $end->data = ['do' => $back, 'captured' => true] + $end->data;
        $end->save();
    }

    /** @param array<string, mixed> $do @return list<array{0: string, 1: string}> */
    private function wipeMoves(Job $job, ServerFiles $files, array $do): array
    {
        if (isset($job->data['moves'])) {
            return $job->data['moves'];
        }
        $plan = Saves::plan((new Saves($this->server, $files))->all(), $do['kind'], $do['map'] ?? null, $do['people'] ?? false);
        throw_if($plan['move'] === [], Refused::class, 'nothing');
        $kept = ServerFiles::OURS."/{$job->id}";
        $moves = array_map(fn (string $path): array => [Place::SAVES."/$path", "$kept/$path"], $plan['move']);
        $this->remember($job, ['moves' => $moves, 'kept' => $kept, 'about' => ['files' => count($plan['goes']), 'bytes' => array_sum(array_column($plan['goes'], 'size'))] + ($job->data['about'] ?? [])]);

        return $moves;
    }

    /** Puts a wipe back. What the game made since goes aside first, so nothing is lost either way. @return list<array{0: string, 1: string}> */
    private function backMoves(Job $job, ServerFiles $files, array $do): array
    {
        if (isset($job->data['moves'])) {
            return $job->data['moves'];
        }
        $old = Job::query()->where('server_id', $this->server->id)->find($do['job']);
        throw_if($old === null || ! isset($old->data['kept'], $old->data['moves']), Refused::class, 'kept_gone');
        $aside = ServerFiles::OURS."/{$job->id}";
        $back = $mine = [];
        foreach ($old->data['moves'] as [$home, $there]) {
            // A wipe that stopped half way moved only some; a way back that stopped brought only some.
            if (! $files->has($there)) {
                continue;
            }
            if ($files->has($home)) {
                $mine[] = [$home, "$aside/".substr($home, strlen(Place::SAVES) + 1)];
            }
            $back[] = [$there, $home];
        }
        throw_if($back === [], Refused::class, 'kept_gone');
        $moves = [...$mine, ...$back];
        // What goes aside now can come back the same way.
        $this->remember($job, ['moves' => $moves] + ($mine !== [] ? ['kept' => $aside, 'undo' => $mine] : []));

        return $moves;
    }

    private function to(Job $job, string $step): int
    {
        $job->step = $step;
        $job->save();

        return 0;
    }

    private function end(Job $job, string $status, ?string $note = null): int
    {
        // After a way back, what was put aside is what this job can put back.
        if (isset($job->data['undo'])) {
            $job->data = ['moves' => $job->data['undo']] + array_diff_key($job->data, ['undo' => 0]);
        }
        $job->status = $status;
        $job->note = $note;
        $job->save();
        if ($status !== 'done') {
            return 0;
        }
        $server = $this->server ?? $job->server();
        // All of an old wipe is back: there is nothing left to go back to.
        if ($job->kind === 'back' && ($old = Job::query()->where('server_id', $job->server_id)->find($job->data['do'][0]['job'] ?? 0)) !== null) {
            $old->data = array_diff_key($old->data, ['kept' => 0]);
            $old->save();
        }
        Activity::event("server:arktools.{$job->kind}")->subject($server)->property(['name' => (string) ($job->data['about']['name'] ?? '')])->log();
        match ($job->kind) {
            'event' => Tell::about('event_begun', $server, ['hours' => (string) ($job->data['about']['name'] ?? '')]),
            'event_end' => Tell::about('event_ended', $server),
            'wipe' => Tell::about('wipe_done', $server),
            default => null,
        };

        return 0;
    }

    /**
     * The end of an event could not be done: it stays waiting and is tried again, after a minute at first and then every half hour at the
     * latest. The first time it is said aloud.
     */
    public static function later(Job $job, Server $server, string $why): void
    {
        $tries = 1 + (int) ($job->data['tries'] ?? 0);
        $job->data = ['tries' => $tries] + $job->data;
        Jobs::postpone($job, now()->addMinutes(min(30, 2 ** min($tries - 1, 5))), $why);
        if ($tries === 1) {
            Activity::event('server:arktools.failed_event_end')->subject($server)->log();
            Tell::about('event_failed', $server);
        }
    }

    /** What was stopped for this is started again, unless the files are in between two states. */
    private function fail(Job $job, string $why): void
    {
        // Only the second look went wrong: the files are written, so an event began and keeps its end. An end of an event is given again.
        if (isset($job->data['check']) && $job->kind !== 'event_end') {
            $this->end($job, 'done', 'unsure');

            return;
        }
        if (isset($job->data['stopping']) && ($job->data['start'] ?? false) && ! isset($job->data['moves']) && $job->step !== 'start') {
            try {
                if ($this->console->state() === 'offline') {
                    $this->power->send($this->server, 'start');
                }
            } catch (Throwable $problem) {
                report($problem);
            }
        }
        // Once the values are back and only the start did not work, the event is over.
        if ($job->kind === 'event_end' && $job->step !== 'start') {
            self::later($job, $this->server, $why);

            return;
        }
        if (($job->data['end'] ?? null) !== null) {
            Job::query()->whereKey($job->data['end'])->where('status', 'waiting')->update(['status' => 'cancelled']);
        }
        $this->settle($job);
        $job->status = 'failed';
        $job->note = $why;
        $job->save();
        Activity::event("server:arktools.failed_{$job->kind}")->subject($this->server)->log();
    }

    private function remember(Job $job, array $more): void
    {
        $data = array_filter($more + $job->data, fn (mixed $value): bool => $value !== null);
        if ($data !== $job->data) {
            $job->data = $data;
            $job->save();
        }
    }
}
