<?php

namespace App\Services\Clients;

/** Small private files of a client's own copy, each written whole. */
trait KeepsPrivateFiles
{
    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? storage_path('app/private/client');
    }

    private function file(string $name): string
    {
        return $this->directory.'/'.$name;
    }

    private function prepare(): void
    {
        if (!is_dir($this->directory) && @mkdir($this->directory, 0750, true)) $this->own($this->directory);
        abort_unless(is_dir($this->directory) && is_writable($this->directory), 503);
    }

    /** Written beside the file and moved over it, so a reader never sees half of it. */
    private function write(string $name, string $content): void
    {
        $this->prepare();
        $temporary = $this->file($name).'.'.bin2hex(random_bytes(6));
        abort_unless(file_put_contents($temporary, $content) === strlen($content) && chmod($temporary, 0640) && $this->own($temporary)
            && rename($temporary, $this->file($name)), 503);
    }

    /** A command run by the server's root must leave files the site itself can read and replace. */
    private function own(string $path): bool
    {
        if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) return true;
        return chown($path, fileowner(storage_path())) && chgrp($path, filegroup(storage_path()));
    }
}
