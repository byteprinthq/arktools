<?php

declare(strict_types=1);

namespace ToolsforARK;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Pterodactyl\Services\Daemon\FilesClient;

/** The files of one server, through the node. Paths are always seen from the root of the server. */
final class ServerFiles
{
    /** Everything of ours lies in here, so that a person can find it and remove it. */
    public const string OURS = '.arktools';

    private readonly FilesClient $files;

    /** @var array<string, true> folders that were seen */
    private array $known = ['' => true];

    public function __construct(private readonly Server $server)
    {
        $this->files = Daemon::server($server)->files();
    }

    /** @return array<string, array{name: string, size: int, changed: string, folder: bool}> empty when the folder is not there */
    public function in(string $folder): array
    {
        $folder = trim($folder, '/');
        if (! $this->there($folder)) {
            return [];
        }
        try {
            $found = $this->listing($folder);
        } catch (DaemonConnectionException $problem) {
            throw_unless($this->missing($problem, $folder), $problem);

            return [];
        }
        $all = [];
        // Taken one out after the other, so the node's answer and ours are not both held whole.
        for ($i = 0, $many = count($found); $i < $many; $i++) {
            $file = $found[$i];
            unset($found[$i]);
            $name = $file['name'] ?? null;
            // A link could lead anywhere, so it is not ours to move or read.
            if (! is_string($name) || $name === '' || ($file['symlink'] ?? false) === true) {
                continue;
            }
            $all[$name] = ['name' => $name, 'size' => (int) ($file['size'] ?? 0), 'changed' => (string) ($file['modified'] ?? ''), 'folder' => ($file['file'] ?? true) !== true];
            if ($all[$name]['folder']) {
                $this->known[ltrim("$folder/$name", '/')] = true;
            }
        }
        $this->seen[$folder] = array_fill_keys(array_map(strval(...), array_keys($all)), true);

        return $all;
    }

    /**
     * Asked of the node itself. The panel checks every entry of a listing against its rules, which runs out of memory after some thousands
     * of files and takes the queue worker of the whole panel with it, and a world's folder can hold that many.
     *
     * @return array<int, mixed>
     */
    private function listing(string $folder): array
    {
        $answer = DaemonConnection::forNode($this->server->node)
            ->request('GET', "/api/servers/{$this->server->uuid}/files/list-directory", ['query' => ['directory' => "/$folder"]])->body();
        throw_if(strlen($answer) > 24 * 1024 * 1024, Refused::class, 'too_many');
        $found = json_decode($answer, true, 16, JSON_THROW_ON_ERROR);
        unset($answer);
        throw_unless(is_array($found) && array_is_list($found), \RuntimeException::class, 'The node did not list the folder.');
        throw_if(count($found) > 50_000, Refused::class, 'too_many');

        return $found;
    }

    /** The node writes an error into its log for every folder that is not there. So from the root on, one after the other. */
    private function there(string $folder): bool
    {
        if (! isset($this->known[$folder])) {
            $this->in(str_contains($folder, '/') ? dirname($folder) : '');
        }

        return isset($this->known[$folder]);
    }

    /** @var array<string, array<string, true>> the names in the folders that were listed, kept right while files are moved */
    private array $seen = [];

    /** Is it there? Each folder is asked for once; moveOn() keeps what is known right. */
    public function has(string $path): bool
    {
        $path = trim($path, '/');
        $folder = str_contains($path, '/') ? dirname($path) : '';
        if (! isset($this->seen[$folder])) {
            $this->in($folder);
            $this->seen[$folder] ??= [];
        }

        return isset($this->seen[$folder][basename($path)]);
    }

    /** @param list<array{from: string, to: string}> $moves all at once, and remembered */
    public function moveOn(array $moves): void
    {
        $this->files->renameFiles('/', $moves);
        foreach ($moves as ['from' => $from, 'to' => $to]) {
            $at = str_contains($from, '/') ? dirname($from) : '';
            unset($this->seen[$at][basename($from)]);
            $at = str_contains($to, '/') ? dirname($to) : '';
            if (isset($this->seen[$at])) {
                $this->seen[$at][basename($to)] = true;
            }
        }
    }

    public function text(string $path, int $most = 1_000_000): ?string
    {
        $path = trim($path, '/');
        // The node breaks off when it is asked to read a folder, which looks as if it were away.
        if ($this->in(str_contains($path, '/') ? dirname($path) : '')[basename($path)]['folder'] ?? true) {
            return null;
        }
        try {
            return $this->files->getContent('/'.$path, $most);
        } catch (DaemonConnectionException $problem) {
            throw_unless($this->missing($problem, $path), $problem);

            return null;
        }
    }

    /** Wings answers 404 for what is not there, but 500 when already a folder above it is missing. */
    private function missing(DaemonConnectionException $problem, string $path): bool
    {
        if (in_array($problem->getStatusCode(), [400, 404], true)) {
            return true;
        }
        $path = trim($path, '/');
        $above = str_contains($path, '/') ? dirname($path) : '/';

        return $path !== '' && $problem->getStatusCode() === 500 && ! isset($this->in($above)[basename($path)]);
    }

    public function write(string $path, string $content): void
    {
        $this->files->putContent('/'.$path, $content);
    }

    /** With every folder above it. */
    public function folder(string $path): void
    {
        $above = '';
        foreach (explode('/', $path) as $part) {
            if (! $this->there($above.$part)) {
                $this->files->createDirectory($part, '/'.$above);
                $this->known[$above.$part] = true;
            }
            $above .= "$part/";
        }
    }

    /** @param list<array{from: string, to: string}> $moves */
    public function move(array $moves): void
    {
        foreach (array_chunk($moves, 50) as $some) {
            $this->files->renameFiles('/', $some);
        }
    }

    public function remove(string ...$paths): void
    {
        $this->files->deleteFiles('/', array_values($paths));
        $this->known = ['' => true];
    }
}
