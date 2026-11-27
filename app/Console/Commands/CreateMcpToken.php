<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cookbook:mcp-token {user : The user (id or email)} {--name=Claude : A name for the token, e.g. the client it is for} {--revoke : Delete the user\'s MCP tokens with this name instead of making one}')]
#[Description('Make a personal access token for the cookbook\'s MCP server (/mcp/cookbook). The token is shown once.')]
class CreateMcpToken extends Command
{
    public const ABILITY = 'mcp';

    public function handle(): int
    {
        $user = User::query()
            ->where('id', $this->argument('user'))
            ->orWhere('email', $this->argument('user'))
            ->first();
        if ($user === null) {
            $this->error("User not found: {$this->argument('user')}");

            return self::FAILURE;
        }

        $name = (string) $this->option('name');

        if ($this->option('revoke')) {
            $deleted = $user->tokens()->where('name', $name)->delete();
            $this->info("Deleted {$deleted} token(s) named \"{$name}\" of {$user->email}.");

            return self::SUCCESS;
        }

        $token = $user->createToken($name, [self::ABILITY]);

        $this->info("Token \"{$name}\" for {$user->email}. It is shown only now; keep it like a password:");
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
