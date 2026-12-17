<?php

namespace Tests\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * El servidor de los tests de navegador entrega mal las cookies y no interpreta
 * los formularios con archivos. Los deja como lo haría PHP.
 */
class NormalizeBrowserRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach (array_filter(explode('; ', (string) $request->header('Cookie'))) as $cookie) {
            [$name, $value] = explode('=', $cookie, 2);
            $request->cookies->set($name, urldecode($value));
        }

        if (preg_match('/^multipart\/form-data;.*boundary="?([^";]+)"?/i', (string) $request->header('Content-Type'), $match)) {
            $this->parse($request, $match[1]);
        }

        return $next($request);
    }

    private function parse(Request $request, string $boundary): void
    {
        $fields = [];
        $files = [];

        foreach (array_slice(explode("--{$boundary}", $request->getContent()), 1, -1) as $part) {
            [$headers, $body] = explode("\r\n\r\n", $part, 2);
            $body = substr($body, 0, -2);
            preg_match('/name="([^"]*)"/', $headers, $name);

            if (! preg_match('/filename="([^"]*)"/', $headers, $filename)) {
                $fields[] = urlencode($name[1]).'='.urlencode($body);

                continue;
            }

            $path = tempnam(sys_get_temp_dir(), 'e2e');
            file_put_contents($path, $body);
            $files[] = urlencode($name[1]).'='.urlencode("{$path}|{$filename[1]}");
        }

        parse_str(implode('&', $fields), $parsedFields);
        parse_str(implode('&', $files), $parsedFiles);
        array_walk_recursive($parsedFiles, function (string &$file): void {
            [$path, $name] = explode('|', $file, 2);
            $file = new UploadedFile($path, $name, test: true);
        });

        $request->request->add($parsedFields);
        $request->files->add($parsedFiles);
    }
}
