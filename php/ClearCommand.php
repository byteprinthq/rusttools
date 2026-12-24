<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Console\Command;
use Pterodactyl\Models\Server;

/** For before the extension is removed: the panel cleans its own database, this cleans the servers. */
final class ClearCommand extends Command
{
    protected $signature = 'rusttools:clear {--force : Do not ask}';

    protected $description = 'Deletes the old worlds and plugin versions that Tools for Rust keeps on the servers.';

    public function handle(): int
    {
        if (Wipe::query()->where('status', 'running')->exists()) {
            $this->error('A wipe is running. Wait for it or cancel it first.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('Delete the folder '.ServerFiles::OURS.' on every server of this game? Going back to an old world is not possible after that.')) {
            return self::FAILURE;
        }
        $failed = 0;
        foreach (Server::query()->whereIn('id', Wipe::query()->select('server_id'))->get()->concat(Server::query()->get()->filter(Place::fits(...)))->unique('id') as $server) {
            try {
                $files = new ServerFiles($server);
                if (isset($files->in('/')[ServerFiles::OURS])) {
                    $files->remove(ServerFiles::OURS);
                    $this->line("Cleared: $server->name");
                }
                Wipe::query()->where('server_id', $server->id)->update(['kept' => false]);
            } catch (\Throwable $problem) {
                $failed++;
                $this->warn("Not cleared, its node does not answer: $server->name");
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
