<?php

/*
 * Cruza los casos de docs/casos-prueba con los tests que llevan su código, su
 * último resultado y las rutas de la app. Uso: php resumen.php [filtro]
 */

const CODE = '[A-Z]{3}-\d+(?:\.\d+[a-z]?)?';
const PRIORITIES = ['Crítica', 'Alta', 'Media'];
const FOLDERS = ['Navegador' => 'Browser', 'Feature' => 'Feature', 'Unit' => 'Unit', 'Manual' => null];

$filter = $argv[1] ?? '';
$cases = [];
$patterns = [];
$problems = [];

/** Cada documento: secciones con su línea de rutas y tablas que se leen por su encabezado. */
foreach (glob('docs/casos-prueba/*.md') as $file) {
    $columns = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (str_starts_with($line, '**Rutas:**')) {
            preg_match_all('/`([^`]+)`/', $line, $routes);
            foreach ($routes[1] as $route) {
                $patterns[$route] = basename($file);
            }

            continue;
        }
        if (str_starts_with($line, '| Código |')) {
            $columns = array_map('trim', explode('|', trim($line, '| ')));

            continue;
        }
        if (! preg_match('/^\| ('.CODE.') \|/', $line, $match)) {
            continue;
        }

        $code = $match[1];
        $cells = array_map('trim', explode('|', trim($line, '| ')));
        if (count($cells) !== count($columns)) {
            $problems[] = "{$code} no tiene las ".count($columns)." columnas de su tabla en {$file}.";

            continue;
        }
        $row = array_combine($columns, $cells);
        $type = $row['Prueba'] ?? 'Navegador';

        if (isset($cases[$code])) {
            $problems[] = "El código {$code} está repetido.";
        }
        if (! in_array($row['Prioridad'], PRIORITIES, true)) {
            $problems[] = "{$code} tiene la prioridad «{$row['Prioridad']}»: usá ".implode(', ', PRIORITIES).'.';
        }
        if (! array_key_exists($type, FOLDERS)) {
            $problems[] = "{$code} tiene la prueba «{$type}»: usá ".implode(', ', array_keys(FOLDERS)).'.';
        }
        if (isset($row['Pasos']) && $row['Pasos'] === '') {
            $problems[] = "{$code} no dice los pasos.";
        }
        foreach (array_filter(array_map('trim', explode(',', $row['Rutas'] ?? ''))) as $route) {
            $patterns[$route] = $code;
        }

        $cases[$code] = [
            'priority' => $row['Prioridad'],
            'name' => $row['Caso'] ?? $row['Flujo'],
            'type' => $type,
            'status' => $type === 'Manual' ? 'manual' : 'sin test',
        ];
    }
}

/** Todo test de navegador lleva un código; en Feature y Unit, solo los que prueban un caso. */
foreach (['Browser', 'Feature', 'Unit'] as $folder) {
    $files = new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("tests/{$folder}")), '/Test\.php$/');
    foreach ($files as $file) {
        // Cada test, hasta el siguiente: así se ve si está marcado como falla conocida.
        $source = file_get_contents($file);
        preg_match_all('/^(?:it|test)\(\s*[\'"](.*?)[\'"]/m', $source, $names, PREG_OFFSET_CAPTURE);
        foreach ($names[1] as $index => [$name, $offset]) {
            $body = substr($source, $offset, ($names[1][$index + 1][1] ?? strlen($source)) - $offset);
            if (! preg_match('/^('.CODE.') /', $name, $match)) {
                if ($folder === 'Browser') {
                    $problems[] = "El test «{$name}» no empieza con el código de un caso.";
                }

                continue;
            }
            $code = $match[1];
            if (! isset($cases[$code])) {
                $problems[] = "El test «{$name}» no corresponde a ningún caso de docs/casos-prueba.";

                continue;
            }
            $expected = FOLDERS[$cases[$code]['type']] ?? null;
            if ($expected !== $folder) {
                $problems[] = "{$code} dice Prueba «{$cases[$code]['type']}», pero su test está en tests/{$folder}.";
            }
            if (str_contains($body, "->skip('Falla conocida")) {
                $cases[$code]['status'] = 'conocida';
            } elseif ($cases[$code]['status'] === 'sin test') {
                $cases[$code]['status'] = 'sin correr';
            }
        }
    }
}

if (is_file('.e2e/junit.xml')) {
    foreach (simplexml_load_file('.e2e/junit.xml')->xpath('//testcase') as $case) {
        if (! preg_match('/(?<![\w.-])('.CODE.')(?![\w.])/', (string) $case['name'], $match) || ! isset($cases[$match[1]])) {
            continue;
        }
        $code = $match[1];
        if (isset($case->failure) || isset($case->error)) {
            $cases[$code]['status'] = 'falla';
        } elseif (! isset($case->skipped) && ! in_array($cases[$code]['status'], ['falla', 'conocida'], true)) {
            $cases[$code]['status'] = 'pasa';
        }
    }
}

preg_match_all('/^- `([^`]+)`:/m', file_get_contents('docs/casos-prueba/README.md'), $ignored);
$used = [];
$routes = json_decode((string) shell_exec('php artisan route:list --except-vendor --json'), true)
    ?? exit("✗ No se pudieron leer las rutas de la app.\n");

foreach ($routes as $route) {
    $name = $route['name'] ?? str_replace('|HEAD', '', $route['method']).' '.$route['uri'];
    $matches = array_filter([...$ignored[1], ...array_keys($patterns)], fn (string $pattern): bool => fnmatch($pattern, $name));
    $used = [...$used, ...$matches];
    if ($matches === []) {
        $problems[] = "La ruta {$name} no está en ningún caso: agregá el que la usa.";
    }
}
foreach (array_diff_key($patterns, array_flip($used)) as $route => $owner) {
    $problems[] = "{$owner} nombra la ruta {$route}, que no existe.";
}

/** VEN muestra el módulo, VEN-1 una sección y VEN-1.1 un caso. */
$shown = array_filter($cases, fn (string $code): bool => $filter === '' || $code === $filter
    || str_starts_with($code, $filter.(str_contains($filter, '-') ? '.' : '-')), ARRAY_FILTER_USE_KEY);
uksort($shown, 'strnatcmp');

$groups = ['falla' => '✗ Fallan', 'conocida' => '⚠ Fallas conocidas, sin arreglar todavía', 'pasa' => '✓ Pasan', 'sin correr' => '· Con test, sin correr', 'sin test' => '○ Sin test', 'manual' => '◇ Manuales'];
$report = '# Estado de los casos de prueba — '.date('d/m/Y H:i')." UTC\n";

foreach ($groups as $status => $title) {
    $group = array_filter($shown, fn (array $case): bool => $case['status'] === $status);
    if ($group === []) {
        continue;
    }
    $report .= "\n## {$title} (".count($group).")\n\n";
    // Lo crítico primero: es lo que conviene arreglar o cubrir antes.
    uasort($group, fn (array $a, array $b): int => array_search($a['priority'], PRIORITIES) <=> array_search($b['priority'], PRIORITIES));
    foreach ($group as $code => $case) {
        $report .= "- {$code} [{$case['priority']}, {$case['type']}] {$case['name']}\n";
    }
}
if ($problems !== []) {
    $report .= "\n## ! Para corregir en los casos (".count($problems).")\n\n- ".implode("\n- ", $problems)."\n";
}

file_put_contents('.e2e/estado.md', $report);
echo "\n{$report}\n";

exit($problems === [] ? 0 : 1);
