<?php
/**
 * Generador mínimo de reportes PDF (sin dependencias externas) para tablas
 * con texto en español. Usa las fuentes estándar Helvetica/Helvetica-Bold
 * con codificación WinAnsi, divide filas largas y agrega páginas cuando hace
 * falta. El ancho de cada columna se toma del arreglo $anchos (en puntos).
 */
class ReportePdf {
    private $pageW = 841.89;
    private $pageH = 595.28;
    private $margenL = 28.0;
    private $margenR = 28.0;
    private $margenTop = 28.0;
    private $margenBottom = 30.0;

    private $titulo = '';
    private $subtitulo = '';
    private $encabezados = [];
    private $anchos = [];
    private $fontSize = 7.4;
    private $fontHeaderSize = 7.8;
    private $lineHeight = 9.2;
    private $padX = 3.5;
    private $padY = 3.0;

    private $paginas = [];
    private $actual = '';
    private $numPagina = 0;
    private $y = 0.0;

    /** Anchos AFM (milésimas) de Helvetica para ASCII 32..126. */
    private static $widthHelvetica = [
        278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,
        556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
        1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,
        667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
        333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,
        556,556,333,500,278,556,500,722,500,500,500,334,260,334,584
    ];

    /** Anchos AFM (milésimas) de Helvetica-Bold para ASCII 32..126. */
    private static $widthHelveticaBold = [
        278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,
        556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,
        975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,
        667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,
        333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,
        611,611,389,556,333,611,556,778,556,556,500,389,280,389,584
    ];

    private function __construct($titulo, $subtitulo, array $encabezados, array $anchos) {
        $this->titulo      = (string)$titulo;
        $this->subtitulo   = (string)$subtitulo;
        $this->encabezados = array_values($encabezados);
        $this->anchos      = array_values($anchos);
    }

    /**
     * Genera un PDF de una tabla.
     *
     * @param string $titulo      título principal
     * @param string $subtitulo   filtros / totales / fecha de generación
     * @param array  $encabezados títulos de columna
     * @param array  $filas       filas; cada fila es un arreglo indexado de celdas
     * @param array  $anchos      ancho en puntos de cada columna
     * @return string bytes del PDF
     */
    public static function tabla($titulo, $subtitulo, array $encabezados, array $filas, array $anchos) {
        $pdf = new self($titulo, $subtitulo, $encabezados, $anchos);
        $pdf->generar($filas);
        return $pdf->construir();
    }

    private function generar(array $filas) {
        $this->agregarPagina(false);

        if (!$filas) {
            $this->y -= 12;
            $this->texto($this->margenL, $this->y, 'No hay registros para los filtros aplicados.', 'F1', 8.5, 0.35);
            return;
        }

        $indice = 0;
        foreach ($filas as $fila) {
            $indice++;
            $celdas = array_values($fila);
            $lineasPorCelda = [];
            $maxLineas = 1;

            foreach ($this->encabezados as $c => $_) {
                $texto = isset($celdas[$c]) ? (string)$celdas[$c] : '';
                $ancho = max(8.0, $this->anchos[$c] - (2 * $this->padX));
                $lineas = $this->envolver($texto, 'F1', $this->fontSize, $ancho);
                $lineasPorCelda[$c] = $lineas;
                $maxLineas = max($maxLineas, count($lineas));
            }

            $alto = ($maxLineas * $this->lineHeight) + (2 * $this->padY);
            if ($this->y - $alto < $this->margenBottom) {
                $this->agregarPagina(true);
            }

            $xInicial = $this->margenL;
            if ($indice % 2 === 0) {
                $this->rect($xInicial, $this->y - $alto, array_sum($this->anchos), $alto, 0.975, 0.98, 0.985);
            }

            $x = $xInicial;
            foreach ($this->encabezados as $c => $_) {
                $anchoCol = $this->anchos[$c];
                $lineas   = $lineasPorCelda[$c];
                $yTexto   = $this->y - $this->padY - $this->fontSize;
                foreach ($lineas as $linea) {
                    if ($linea !== '') {
                        $this->textoBytes($x + $this->padX, $yTexto, $linea, 'F1', $this->fontSize, 0.12);
                    }
                    $yTexto -= $this->lineHeight;
                }
                $x += $anchoCol;
            }

            $this->dibujarBordesFila($xInicial, $this->y, array_sum($this->anchos), $alto);
            $this->y -= $alto;
        }
    }

    private function agregarPagina($continuacion) {
        if ($this->numPagina > 0) {
            $this->finalizarPagina();
        }
        $this->numPagina++;
        $this->actual = '';
        $this->y = $this->pageH - $this->margenTop;

        if (!$continuacion) {
            $this->texto($this->margenL, $this->y - 12, $this->titulo, 'F2', 14, 0.08);
            $this->y -= 22;
            if ($this->subtitulo !== '') {
                foreach ($this->envolver($this->subtitulo, 'F1', 8.2, $this->pageW - $this->margenL - $this->margenR) as $linea) {
                    $this->textoBytes($this->margenL, $this->y, $linea, 'F1', 8.2, 0.35);
                    $this->y -= 10.5;
                }
                $this->y -= 3;
            }
            $this->linea($this->margenL, $this->y, $this->pageW - $this->margenR, $this->y, 0.75, 0.5);
            $this->y -= 8;
        } else {
            $this->texto($this->margenL, $this->y - 10, $this->titulo . ' (continuación)', 'F2', 10.5, 0.15);
            $this->y -= 17;
            $this->linea($this->margenL, $this->y, $this->pageW - $this->margenR, $this->y, 0.75, 0.5);
            $this->y -= 6;
        }

        $this->dibujarEncabezadoTabla();
    }

    private function dibujarEncabezadoTabla() {
        $lineasPorCelda = [];
        $maxLineas = 1;
        foreach ($this->encabezados as $c => $encabezado) {
            $ancho = max(8.0, $this->anchos[$c] - (2 * $this->padX));
            $lineas = $this->envolver((string)$encabezado, 'F2', $this->fontHeaderSize, $ancho);
            $lineasPorCelda[$c] = $lineas;
            $maxLineas = max($maxLineas, count($lineas));
        }
        $alto = ($maxLineas * $this->lineHeight) + (2 * $this->padY);
        $anchoTotal = array_sum($this->anchos);

        $this->rect($this->margenL, $this->y - $alto, $anchoTotal, $alto, 0.89, 0.92, 0.94);

        $x = $this->margenL;
        foreach ($this->encabezados as $c => $_) {
            $yTexto = $this->y - $this->padY - $this->fontHeaderSize;
            foreach ($lineasPorCelda[$c] as $linea) {
                if ($linea !== '') {
                    $this->textoBytes($x + $this->padX, $yTexto, $linea, 'F2', $this->fontHeaderSize, 0.10);
                }
                $yTexto -= $this->lineHeight;
            }
            $x += $this->anchos[$c];
        }

        $this->dibujarBordesFila($this->margenL, $this->y, $anchoTotal, $alto);
        $this->y -= $alto;
    }

    private function dibujarBordesFila($x, $yTop, $anchoTotal, $alto) {
        $this->rectLinea($x, $yTop - $alto, $anchoTotal, $alto, 0.72, 0.4);
        $xActual = $x;
        foreach ($this->anchos as $ancho) {
            $this->linea($xActual, $yTop, $xActual, $yTop - $alto, 0.82, 0.3);
            $xActual += $ancho;
        }
        $this->linea($x + $anchoTotal, $yTop, $x + $anchoTotal, $yTop - $alto, 0.82, 0.3);
    }

    private function finalizarPagina() {
        $this->texto($this->margenL, 16, 'Clínica Vida Salud', 'F1', 7, 0.45);
        $derecha = 'Página ' . $this->numPagina;
        $ancho = $this->anchoTexto($derecha, 'F1', 7);
        $this->texto($this->pageW - $this->margenR - $ancho, 16, $derecha, 'F1', 7, 0.45);
        $this->paginas[] = $this->actual;
    }

    private function envolver($texto, $fuente, $tam, $anchoMax) {
        $encoded = self::aWinAnsi($texto);
        $encoded = preg_replace('/[\r\n\t]+/', ' ', $encoded);
        $encoded = trim((string)$encoded);
        if ($encoded === '') {
            return [''];
        }

        $palabras = explode(' ', $encoded);
        $lineas   = [];
        $actual   = '';

        foreach ($palabras as $palabra) {
            if ($palabra === '') {
                continue;
            }
            $prueba = $actual === '' ? $palabra : $actual . ' ' . $palabra;
            if ($this->anchoTextoBytes($prueba, $fuente, $tam) <= $anchoMax) {
                $actual = $prueba;
                continue;
            }
            if ($actual !== '') {
                $lineas[] = $actual;
                $actual = '';
            }
            // Palabra más larga que la columna: se corta por caracteres.
            if ($this->anchoTextoBytes($palabra, $fuente, $tam) > $anchoMax) {
                $parte = '';
                $largo = strlen($palabra);
                for ($i = 0; $i < $largo; $i++) {
                    $candidato = $parte . $palabra[$i];
                    if ($parte !== '' && $this->anchoTextoBytes($candidato, $fuente, $tam) > $anchoMax) {
                        $lineas[] = $parte;
                        $parte = $palabra[$i];
                    } else {
                        $parte = $candidato;
                    }
                }
                $actual = $parte;
            } else {
                $actual = $palabra;
            }
        }
        if ($actual !== '') {
            $lineas[] = $actual;
        }
        return $lineas ?: [''];
    }

    private static function aWinAnsi($texto) {
        $texto = str_replace(
            ['–', '—', '−', '·', '…', '→', "\xC2\xA0"],
            ['-', '-', '-', '-', '...', '->', ' '],
            (string)$texto
        );
        $convertido = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $texto);
        if ($convertido === false) {
            $convertido = preg_replace('/[^\x20-\x7E]/', '?', $texto);
        }
        return (string)$convertido;
    }

    private function anchoTexto($texto, $fuente, $tam) {
        return $this->anchoTextoBytes(self::aWinAnsi($texto), $fuente, $tam);
    }

    private function anchoTextoBytes($encoded, $fuente, $tam) {
        $tabla = $fuente === 'F2' ? self::$widthHelveticaBold : self::$widthHelvetica;
        $total = 0.0;
        $largo = strlen($encoded);
        for ($i = 0; $i < $largo; $i++) {
            $byte = ord($encoded[$i]);
            if ($byte >= 32 && $byte <= 126) {
                $total += $tabla[$byte - 32];
            } elseif ($byte > 126) {
                $total += $fuente === 'F2' ? 611 : 556;
            }
        }
        return ($total / 1000.0) * $tam;
    }

    private function texto($x, $y, $texto, $fuente, $tam, $gris) {
        if ((string)$texto === '') {
            return;
        }
        $this->textoBytes($x, $y, self::aWinAnsi($texto), $fuente, $tam, $gris);
    }

    private function textoBytes($x, $y, $encoded, $fuente, $tam, $gris) {
        if ((string)$encoded === '') {
            return;
        }
        $escapado = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $encoded);
        $this->actual .= sprintf(
            "BT %.2F %.2F Td /%s %.2F Tf %.2F g (%s) Tj ET\n",
            $x, $y, $fuente, $tam, $gris, $escapado
        );
    }

    private function linea($x1, $y1, $x2, $y2, $gris, $ancho) {
        $this->actual .= sprintf(
            "%.2F G %.2F w %.2F %.2F m %.2F %.2F l S\n",
            $gris, $ancho, $x1, $y1, $x2, $y2
        );
    }

    private function rect($x, $y, $ancho, $alto, $r, $g, $b) {
        $this->actual .= sprintf(
            "%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n",
            $r, $g, $b, $x, $y, $ancho, $alto
        );
    }

    private function rectLinea($x, $y, $ancho, $alto, $gris, $lineWidth) {
        $this->actual .= sprintf(
            "%.2F G %.2F w %.2F %.2F %.2F %.2F re S\n",
            $gris, $lineWidth, $x, $y, $ancho, $alto
        );
    }

    private function construir() {
        if ($this->numPagina > count($this->paginas)) {
            $this->finalizarPagina();
        }
        $n = count($this->paginas);
        $font1 = 3 + (2 * $n);
        $font2 = $font1 + 1;
        $maxObj = $font2;

        $objs = [];
        $objs[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $kids = [];
        for ($i = 0; $i < $n; $i++) {
            $kids[] = (3 + (2 * $i)) . ' 0 R';
        }
        $objs[2] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count {$n} >>";

        for ($i = 0; $i < $n; $i++) {
            $pageId    = 3 + (2 * $i);
            $contentId = $pageId + 1;
            $objs[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 "
                . $this->pageW . " " . $this->pageH . "] "
                . "/Resources << /Font << /F1 {$font1} 0 R /F2 {$font2} 0 R >> >> "
                . "/Contents {$contentId} 0 R >>";
            $stream = $this->paginas[$i];
            $objs[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n"
                . $stream . "\nendstream";
        }

        $objs[$font1] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objs[$font2] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        for ($id = 1; $id <= $maxObj; $id++) {
            if (!isset($objs[$id])) {
                $objs[$id] = '<< >>';
            }
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $objs[$id] . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . ($maxObj + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id <= $maxObj; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $pdf .= "trailer\n<< /Size " . ($maxObj + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xref . "\n%%EOF\n";
        return $pdf;
    }
}
