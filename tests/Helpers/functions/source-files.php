<?php

declare(strict_types=1);

/**
 * @param  list<string>  $directories
 * @return list<string>
 */
function phpFilesUnder(array $directories): array
{
    $root = dirname(__DIR__, 3).'/';
    $files = [];

    foreach ($directories as $directory) {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = str_replace($root, '', $file->getPathname());
            }
        }
    }

    return $files;
}

/**
 * The folders app/Domain and app/Web may hold, by area.
 *
 * @return list<string> paths from the repository root, such as app/Domain/Records/Actions
 */
function areaFolders(string $layer, string $folder = '*'): array
{
    $root = dirname(__DIR__, 3).'/';

    return array_map(
        static fn (string $path): string => substr($path, strlen($root)),
        glob("{$root}app/{$layer}/*/{$folder}", GLOB_ONLYDIR) ?: [],
    );
}

/**
 * @return list<string> the namespaces of those folders
 */
function areaNamespaces(string $layer, string $folder): array
{
    return array_map(static fn (string $path): string => 'App'.str_replace('/', '\\', substr($path, strlen('app'))), areaFolders($layer, $folder));
}

/**
 * The class a path stands for, or null when the file declares another namespace. Loading such a file twice is fatal.
 */
function classAt(string $path): ?string
{
    $class = 'App'.str_replace(['/', '.php'], ['\\', ''], substr($path, strlen('app')));
    $namespace = substr($class, 0, (int) strrpos($class, '\\'));

    return str_contains((string) file_get_contents(dirname(__DIR__, 3).'/'.$path), "\nnamespace {$namespace};\n") ? $class : null;
}

/**
 * @return list<class-string>
 */
function areaClasses(string $layer, string $folder): array
{
    $folders = array_map(static fn (string $path): string => dirname(__DIR__, 3).'/'.$path, areaFolders($layer, $folder));

    return array_values(array_filter(array_map(classAt(...), phpFilesUnder($folders))));
}
