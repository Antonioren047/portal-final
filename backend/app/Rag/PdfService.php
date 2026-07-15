<?php

class PdfService
{
    public function extractPages(string $path): array
    {
        $pdftotext = $this->findBinary('pdftotext');
        if (!$pdftotext) {
            throw new RuntimeException('No se encontró pdftotext. Instala Poppler y agrega pdftotext al PATH para procesar PDFs.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sr_pdf_') . '.txt';
        $command = '"' . $pdftotext . '" -layout -enc UTF-8 "' . $path . '" "' . $tmp . '"';
        exec($command, $output, $code);
        if ($code !== 0 || !is_file($tmp)) {
            throw new RuntimeException('No se pudo extraer texto del PDF.');
        }

        $text = trim(file_get_contents($tmp));
        @unlink($tmp);
        if ($text === '') {
            throw new RuntimeException('El PDF no contiene texto extraíble. El procesamiento visual de PDFs escaneados se completará con Poppler render + Vision.');
        }

        return [['page' => 1, 'content' => $text, 'source' => 'pdftotext']];
    }

    private function findBinary(string $name): ?string
    {
        $suffix = stripos(PHP_OS, 'WIN') === 0 ? '.exe' : '';
        $configuredPath = Env::get('POPPLER_BIN_PATH', '');
        if ($configuredPath !== '') {
            $candidate = rtrim($configuredPath, '/\\') . DIRECTORY_SEPARATOR . $name . $suffix;
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        $paths = explode(PATH_SEPARATOR, getenv('PATH') ?: '');
        foreach ($paths as $path) {
            $candidate = rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $name . $suffix;
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        return null;
    }
}
