<?php

/** Muestra en la terminal el resultado que dejó analizar.sh en .sonar/. */
$read = fn (string $file): array => json_decode((string) file_get_contents(".sonar/{$file}.json"), true) ?? [];

$names = [
    'new_coverage' => 'Cobertura del código nuevo (%)',
    'new_duplicated_lines_density' => 'Código nuevo duplicado (%)',
    'new_violations' => 'Problemas nuevos',
    'new_security_hotspots_reviewed' => 'Puntos de seguridad revisados (%)',
];

foreach ($read('gate')['projectStatus']['conditions'] ?? [] as $condition) {
    $limit = ($condition['comparator'] === 'LT' ? 'mínimo ' : 'máximo ').$condition['errorThreshold'];
    $mark = $condition['status'] === 'OK' ? '✓' : '✗';
    $name = $names[$condition['metricKey']] ?? $condition['metricKey'];
    echo "  {$mark} {$name}: ".round((float) $condition['actualValue'], 1)." ({$limit})\n";
}

foreach ($read('issues')['issues'] ?? [] as $issue) {
    $file = explode(':', $issue['component'], 2)[1];
    echo "  - {$file}:".($issue['line'] ?? 1)." [{$issue['rule']}] {$issue['message']}\n";
}
