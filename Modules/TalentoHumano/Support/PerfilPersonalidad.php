<?php

namespace Modules\TalentoHumano\Support;

/**
 * Perfil del test de personalidad de SENA Empresa (cinco dimensiones, 8 afirmaciones cada una, escala de 1 a 7).
 * Cada dimensión se ubica entre dos polos según la suma de sus 8 respuestas: de 32 en adelante (la mitad de la escala) gana el
 * primer polo y por debajo el segundo. Es un apoyo para la psicóloga; no es un diagnóstico y no decide la selección.
 */
class PerfilPersonalidad
{
    public const PREGUNTAS = 40;
    private const POR_DIMENSION = 8;

    private const DIMENSIONES = [
        'mente' => [
            'titulo' => 'Mente',
            'pregunta' => 'Cómo se relaciona con los demás',
            'alto' => ['Extrovertido', 'E', 'Se energiza con la gente, conversa con facilidad y piensa mejor en voz alta; en un cargo se siente cómodo atendiendo, coordinando y trabajando en equipo.'],
            'bajo' => ['Introvertido', 'I', 'Recupera energía en la calma, escucha antes de opinar y rinde mejor con tareas que le permiten concentrarse; en un cargo aporta con trabajo cuidadoso y reflexivo.'],
        ],
        'energia' => [
            'titulo' => 'Energía',
            'pregunta' => 'Cómo procesa la información',
            'alto' => ['Observador', 'S', 'Se apoya en hechos, detalles y métodos probados; en un cargo se destaca en tareas que piden precisión, procedimientos y registros claros.'],
            'bajo' => ['Intuitivo', 'N', 'Piensa en posibilidades, ideas nuevas y conexiones; en un cargo aporta propuestas de mejora e innovación.'],
        ],
        'naturaleza' => [
            'titulo' => 'Naturaleza',
            'pregunta' => 'Cómo toma decisiones',
            'alto' => ['Pensador', 'T', 'Decide con lógica y objetividad y es directo al opinar; en un cargo aporta criterio para resolver problemas y exigir resultados.'],
            'bajo' => ['Sentimental', 'F', 'Decide teniendo muy en cuenta a las personas y el trato; en un cargo aporta empatía, buen clima y mediación en conflictos.'],
        ],
        'tacticas' => [
            'titulo' => 'Tácticas',
            'pregunta' => 'Cómo organiza su trabajo',
            'alto' => ['Planificador', 'J', 'Prefiere planes, horarios y tareas cerradas a tiempo; en un cargo aporta orden, cumplimiento y seguimiento.'],
            'bajo' => ['Flexible', 'P', 'Se adapta con facilidad a los cambios y trabaja bien improvisando; en un cargo responde bien a imprevistos y a tareas variadas.'],
        ],
        'identidad' => [
            'titulo' => 'Identidad',
            'pregunta' => 'Cómo maneja la presión y la confianza',
            'alto' => ['Seguro', 'A', 'Se mantiene tranquilo bajo presión y se recupera rápido de los errores y las críticas; en un cargo sostiene la calma del equipo.'],
            'bajo' => ['Sensible', 'T', 'Se exige mucho y siente con intensidad la presión y las críticas; en un cargo es cuidadoso con su trabajo y conviene acompañarlo en momentos de mucha carga.'],
        ],
    ];

    /**
     * @param  array<int, int|float|string|null>  $valores Respuestas (1 a 7) en el orden de las 40 afirmaciones.
     * @return array|null  null si no están las 40 respuestas
     */
    public static function calcular(array $valores): ?array
    {
        $valores = array_values($valores);
        if (count($valores) !== self::PREGUNTAS || in_array(null, $valores, true) || in_array('', $valores, true)) {
            return null;
        }

        $dimensiones = [];
        $codigo = '';
        foreach (array_keys(self::DIMENSIONES) as $i => $clave) {
            $d = self::DIMENSIONES[$clave];
            $suma = array_sum(array_map('floatval', array_slice($valores, $i * self::POR_DIMENSION, self::POR_DIMENSION)));
            $porcentaje = (int) round(($suma - self::POR_DIMENSION) * 100 / (self::POR_DIMENSION * 6)); // 0 a 100 hacia el primer polo
            $esAlto = $suma >= self::POR_DIMENSION * 4;
            $polo = $esAlto ? $d['alto'] : $d['bajo'];
            $codigo .= $polo[1];
            $dimensiones[] = [
                'titulo' => $d['titulo'],
                'pregunta' => $d['pregunta'],
                'polo' => $polo[0],
                'letra' => $polo[1],
                'texto' => $polo[2],
                'porcentaje' => $esAlto ? $porcentaje : 100 - $porcentaje,   // fuerza hacia el polo que predomina
                'opuesto' => ($esAlto ? $d['bajo'] : $d['alto'])[0],
                'suma' => $suma,
            ];
        }
        // La identidad se separa con guion (p. ej. EOPJ-S)
        $codigo = substr($codigo, 0, 4) . '-' . substr($codigo, 4);

        return [
            'codigo' => $codigo,
            'resumen' => implode(' · ', array_column($dimensiones, 'polo')),
            'dimensiones' => $dimensiones,
        ];
    }
}
