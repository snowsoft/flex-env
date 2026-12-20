<?php

namespace Sven\FlexEnv;

use Illuminate\Support\Collection;

class Env
{
    /**
     * @var bool
     */
    const COPY_FOR_DISTRIBUTION = true;

    /**
     * @var string
     */
    protected $path;

    /**
     * @var string
     */
    protected $previous;

    /**
     * Instantiate the Env.
     *
     * @param string $path
     */
    public function __construct($path)
    {
        if (!file_exists($path)) {
            file_put_contents($path, '');
        }

        $this->path = $path;
        $this->previous = file_get_contents($path);
    }

    /**
     * Get an entry from the .env file by key.
     *
     * @param string $key
     *
     * @return string
     */
    public function get($key)
    {
        $env = $this->parseFile();

        $result = $env->filter(function (Collection $value) use ($key) {
            return $value->first() == $key;
        })->first();

        return $result instanceof Collection ? $result->get(1) : $result;
    }

    /**
     * Set the value of the given key to the value supplied.
     *
     * @param string $key
     * @param string $value
     * @param bool   $linebreak
     *
     * @return \Sven\FlexEnv\Env
     */
    public function set($key, $value, $linebreak = false)
    {
        $key = trim((string) $key);
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
            throw new \InvalidArgumentException("Invalid .env key name: {$key}");
        }

        // Prevent .env newline/null-byte injection
        $cleanValue = str_replace(["\r", "\n", "\0"], '', (string) $value);
        $oldValue = $this->get($key);

        if ($cleanValue === '' || preg_match('/[\s#="\']/', $cleanValue) || !preg_match('/^\d+$/', $cleanValue)) {
            $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $cleanValue);
            $formatted = "\"{$escaped}\"";
        } else {
            $formatted = $cleanValue;
        }

        $new = $linebreak ? "\n$key=$formatted" : "$key=$formatted";

        if (!is_null($oldValue)) {
            return $this->replaceInFile("$key=$oldValue", $new);
        }

        file_put_contents($this->getPath(), "\n$new", FILE_APPEND | LOCK_EX);
        $this->previous = (string) file_get_contents($this->getPath());

        return $this;
    }

    /**
     * Delete an entry from the .env file.
     *
     * @param string $key
     *
     * @return \Sven\FlexEnv\Env
     */
    public function delete($key)
    {
        $old = $this->get($key);

        $this->replaceInFile("$key=$old", '');

        return $this;
    }

    /**
     * Gets all the key/value pairs from the .env file.
     *
     * @return array
     */
    public function all()
    {
        $env = $this->parseFile();
        $result = [];

        $env->each(function (Collection $value) use (&$result) {
            return $result[$value->first()] = $value->get(1);
        });

        return $result;
    }

    /**
     * Copy the .env file to the given destination.
     *
     * @param string $destination   Full path to copy the file to
     * @param bool   $excludeValues Whether or not to include values
     *
     * @return bool
     */
    public function copy($destination, $excludeValues = false)
    {
        $env = $this->parseFile();

        //
    }

    /**
     * Rolls the .env file back to the way it was before performing the command.
     *
     * @return \Sven\FlexEnv\Env
     */
    public function rollback()
    {
        file_put_contents($this->getPath(), $this->previous, LOCK_EX);

        return $this;
    }

    /**
     * Get the full path to the .env file.
     *
     * @return string
     */
    public function getPath()
    {
        return $this->path;
    }

    /**
     * Parse the .env file contents for easier handling.
     *
     * @return \Illuminate\Support\Collection
     */
    private function parseFile()
    {
        $contents = (string) file_get_contents($this->getPath());
        $lines = new Collection(explode("\n", $contents));
        $result = new Collection();

        $lines->filter(function ($value) {
            return trim($value) !== '' && !str_starts_with(ltrim($value), '#');
        })->each(function ($value) use ($result) {
            if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\=(.*)$/', rtrim($value, "\r"), $regexResult)) {
                array_shift($regexResult);
                $result->push(new Collection($regexResult));
            }
        });

        return $result;
    }

    /**
     * Replace a part of the .env file.
     *
     * @param string $old
     * @param string $new
     * @param int    $append
     *
     * @return \Sven\FlexEnv\Env
     */
    public function replaceInFile($old, $new, $append = 0)
    {
        $contents = (string) file_get_contents($this->getPath());
        $pattern = '~^' . preg_quote((string) $old, '~') . '\r?\n?~m';
        $safeReplacement = str_replace(['\\', '$'], ['\\\\', '\\$'], (string) $new) . "\n";
        $replaceWith = preg_replace($pattern, $safeReplacement, $contents, 1);

        if ($replaceWith !== null) {
            file_put_contents($this->getPath(), $replaceWith, $append | LOCK_EX);
            $this->previous = $replaceWith;
        }

        return $this;
    }
}
