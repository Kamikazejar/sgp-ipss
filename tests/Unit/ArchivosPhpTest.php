<?php

/*
| Ningún archivo PHP puede tener texto antes de "<?php" (ni un salto de línea ni la marca
| BOM): PHP lo envía tal cual al inicio de cada respuesta. Pasó con routes/web.php, que
| empezaba con un salto de línea: las descargas llegaban con un byte de más al principio
| y uno de menos al final, y Word decía que el archivo tenía «contenido ilegible».
*/

test('los archivos PHP empiezan con <?php, sin nada antes', function () {
    $raiz = dirname(__DIR__, 2);
    $malos = [];

    foreach (['app', 'bootstrap', 'config', 'database', 'lang', 'routes', 'public'] as $carpeta) {
        if (! is_dir($raiz.'/'.$carpeta)) {
            continue;
        }

        $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz.'/'.$carpeta, FilesystemIterator::SKIP_DOTS));

        foreach ($archivos as $archivo) {
            $ruta = $archivo->getPathname();

            if (! str_ends_with($ruta, '.php') || str_ends_with($ruta, '.blade.php') || str_contains($ruta, DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR)) {
                continue;
            }

            if (! str_starts_with(file_get_contents($ruta, length: 5), '<?php')) {
                $malos[] = substr($ruta, strlen($raiz) + 1);
            }
        }
    }

    expect($malos)->toBe([]);
});
