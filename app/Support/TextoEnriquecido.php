<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Texto con formato que escriben los revisores (correcciones, motivo de rechazo).
 *
 * El editor del navegador entrega HTML, y ese HTML no es confiable: alguien podría
 * enviar un <script> sin pasar por el editor. Por eso no se "limpia" el HTML recibido,
 * sino que se arma uno nuevo con lo único permitido: párrafos, saltos de línea,
 * negrita, cursiva, subrayado, tachado, listas, tamaño y color de letra. Lo demás se
 * descarta (el texto de las etiquetas desconocidas se conserva, sin la etiqueta).
 *
 * Solo usa PHP (DOMDocument), sin librerías externas.
 */
final class TextoEnriquecido
{
    /** Caracteres de HTML que se aceptan del editor (el texto visible es bastante menos). */
    public const LARGO_MAXIMO = 20000;

    /** Etiqueta recibida => etiqueta que se guarda. */
    private const ETIQUETAS = [
        'p' => 'p', 'div' => 'div', 'h1' => 'p', 'h2' => 'p', 'h3' => 'p', 'h4' => 'p', 'h5' => 'p', 'h6' => 'p',
        'br' => 'br',
        'b' => 'strong', 'strong' => 'strong',
        'i' => 'em', 'em' => 'em',
        'u' => 'u',
        's' => 's', 'strike' => 's', 'del' => 's',
        'ul' => 'ul', 'ol' => 'ol', 'li' => 'li',
        'span' => 'span', 'font' => 'span',
    ];

    /** Etiquetas que se descartan junto con todo su contenido. */
    private const DESCARTAR = [
        'script', 'style', 'template', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
        'noscript', 'noembed', 'noframes', 'svg', 'math', 'textarea', 'select', 'option', 'title',
        'head', 'meta', 'link', 'base', 'xmp', 'plaintext', 'button', 'input',
    ];

    /** Tamaños del editor: clase CSS (sgp.css) por tamaño. "Normal" no lleva clase. */
    public const TAMANOS = ['chico', 'grande', 'muy-grande'];

    /** Profundidad máxima de anidamiento que se respeta; más adentro solo se copia el texto. */
    private const PROFUNDIDAD_MAXIMA = 40;

    /**
     * HTML seguro para guardar y mostrar. Devuelve '' si no queda texto visible.
     */
    public static function limpiar(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $origen = new DOMDocument;
        $anterior = libxml_use_internal_errors(true);
        $origen->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        $cuerpo = $origen->getElementsByTagName('body')->item(0);

        if (! $cuerpo) {
            return '';
        }

        $salida = new DOMDocument('1.0', 'UTF-8');
        $raiz = $salida->appendChild($salida->createElement('div'));
        self::copiarHijos($cuerpo, $raiz, $salida, 0);

        $resultado = '';

        foreach ($raiz->childNodes as $nodo) {
            $resultado .= $salida->saveHTML($nodo);
        }

        $resultado = trim($resultado);

        return self::estaVacio($resultado) ? '' : $resultado;
    }

    private static function estaVacio(string $html): bool
    {
        $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(str_replace("\u{00A0}", ' ', $texto)) === '';
    }

    private static function copiarHijos(DOMNode $origen, DOMNode $destino, DOMDocument $salida, int $profundidad): void
    {
        foreach ($origen->childNodes as $hijo) {
            if ($hijo instanceof DOMText) {
                // Incluye CDATA. El texto se escribe como texto: nunca se interpreta como HTML.
                $destino->appendChild($salida->createTextNode($hijo->nodeValue));

                continue;
            }

            if (! $hijo instanceof DOMElement) {
                continue; // Comentarios e instrucciones de procesamiento.
            }

            $etiqueta = strtolower($hijo->tagName);

            if (in_array($etiqueta, self::DESCARTAR, true)) {
                continue;
            }

            if ($profundidad >= self::PROFUNDIDAD_MAXIMA) {
                $destino->appendChild($salida->createTextNode($hijo->textContent));

                continue;
            }

            $nueva = self::ETIQUETAS[$etiqueta] ?? null;

            if ($nueva === null) {
                // Etiqueta desconocida (enlaces, imágenes, tablas…): se conserva solo su texto.
                self::copiarHijos($hijo, $destino, $salida, $profundidad + 1);

                continue;
            }

            if ($nueva === 'br') {
                $destino->appendChild($salida->createElement('br'));

                continue;
            }

            if ($nueva === 'span') {
                self::copiarSpan($hijo, $destino, $salida, $profundidad);

                continue;
            }

            $elemento = $destino->appendChild($salida->createElement($nueva));
            self::copiarHijos($hijo, $elemento, $salida, $profundidad + 1);
        }
    }

    /**
     * <span style> y <font color size> (lo que producen los navegadores al dar formato)
     * se convierten en etiquetas simples y un <span> con valores ya validados.
     */
    private static function copiarSpan(DOMElement $origen, DOMNode $destino, DOMDocument $salida, int $profundidad): void
    {
        $estilos = self::leerEstilos($origen->getAttribute('style'));

        $color = self::color($origen->getAttribute('color') ?: ($estilos['color'] ?? ''));
        $tamano = $origen->hasAttribute('size')
            ? self::tamanoDesdeFont($origen->getAttribute('size'))
            : self::tamanoDesdeCss($estilos['font-size'] ?? '');

        $envolturas = array_keys(array_filter([
            'strong' => in_array($estilos['font-weight'] ?? '', ['bold', 'bolder', '600', '700', '800', '900'], true),
            'em' => ($estilos['font-style'] ?? '') === 'italic',
            'u' => str_contains($estilos['text-decoration'] ?? $estilos['text-decoration-line'] ?? '', 'underline'),
            's' => str_contains($estilos['text-decoration'] ?? $estilos['text-decoration-line'] ?? '', 'line-through'),
        ]));

        $actual = $destino;

        foreach ($envolturas as $etiqueta) {
            $actual = $actual->appendChild($salida->createElement($etiqueta));
        }

        if ($color !== null || $tamano !== null) {
            $span = $salida->createElement('span');

            if ($tamano !== null) {
                $span->setAttribute('class', 'sgp-texto-'.$tamano);
            }

            if ($color !== null) {
                $span->setAttribute('style', 'color: '.$color);
            }

            $actual = $actual->appendChild($span);
        }

        self::copiarHijos($origen, $actual, $salida, $profundidad + 1);
    }

    /** @return array<string, string> propiedad => valor, en minúsculas. */
    private static function leerEstilos(string $estilo): array
    {
        $estilos = [];

        foreach (explode(';', strtolower($estilo)) as $declaracion) {
            [$propiedad, $valor] = array_pad(explode(':', $declaracion, 2), 2, '');

            if (trim($propiedad) !== '' && trim($valor) !== '') {
                $estilos[trim($propiedad)] = trim($valor);
            }
        }

        return $estilos;
    }

    /** Color como #rrggbb, o null si no es un color simple válido. */
    private static function color(string $valor): ?string
    {
        $valor = strtolower(trim($valor));

        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $valor, $m)) {
            return '#'.$m[1].$m[1].$m[2].$m[2].$m[3].$m[3];
        }

        if (preg_match('/^#[0-9a-f]{6}$/', $valor)) {
            return $valor;
        }

        if (preg_match('/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/', $valor, $m)
            && max($m[1], $m[2], $m[3]) <= 255) {
            return sprintf('#%02x%02x%02x', $m[1], $m[2], $m[3]);
        }

        return null;
    }

    /** <font size="1..7"> del comando fontSize del navegador. */
    private static function tamanoDesdeFont(string $valor): ?string
    {
        return match (trim($valor)) {
            '1', '2' => 'chico',
            '4', '5' => 'grande',
            '6', '7' => 'muy-grande',
            default => null,
        };
    }

    private static function tamanoDesdeCss(string $valor): ?string
    {
        return match ($valor) {
            'x-small', 'small' => 'chico',
            'large', 'x-large' => 'grande',
            'xx-large', 'xxx-large', '-webkit-xxx-large' => 'muy-grande',
            default => null,
        };
    }
}
