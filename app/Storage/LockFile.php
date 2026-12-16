<?php
declare(strict_types=1);

namespace Core\Storage;

/** Opens stable advisory lock files without requiring write access to existing inodes. */
final class LockFile
{
    /** @return resource|false */
    public static function open(string $path)
    {
        if (is_link($path)) return false;
        if (is_file($path)) return @fopen($path, 'r');
        $handle = @fopen($path, 'x');
        if ($handle !== false) return $handle;
        return is_file($path) && !is_link($path) ? @fopen($path, 'r') : false;
    }
}