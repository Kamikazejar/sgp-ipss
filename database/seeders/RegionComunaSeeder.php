<?php

namespace Database\Seeders;

use App\Models\Comuna;
use App\Models\Region;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RegionComunaSeeder extends Seeder
{
    /**
     * División político-administrativa de Chile: 16 regiones y 346 comunas.
     * El código de región es el de la Codificación Única Territorial (CUT).
     * Ordenadas de norte a sur.
     */
    public const REGIONES = [
        '15' => ['Arica y Parinacota', [
            'Arica', 'Camarones', 'Putre', 'General Lagos',
        ]],
        '01' => ['Tarapacá', [
            'Iquique', 'Alto Hospicio', 'Pozo Almonte', 'Camiña', 'Colchane', 'Huara', 'Pica',
        ]],
        '02' => ['Antofagasta', [
            'Antofagasta', 'Mejillones', 'Sierra Gorda', 'Taltal', 'Calama', 'Ollagüe',
            'San Pedro de Atacama', 'Tocopilla', 'María Elena',
        ]],
        '03' => ['Atacama', [
            'Copiapó', 'Caldera', 'Tierra Amarilla', 'Chañaral', 'Diego de Almagro', 'Vallenar',
            'Alto del Carmen', 'Freirina', 'Huasco',
        ]],
        '04' => ['Coquimbo', [
            'La Serena', 'Coquimbo', 'Andacollo', 'La Higuera', 'Paiguano', 'Vicuña', 'Illapel',
            'Canela', 'Los Vilos', 'Salamanca', 'Ovalle', 'Combarbalá', 'Monte Patria', 'Punitaqui',
            'Río Hurtado',
        ]],
        '05' => ['Valparaíso', [
            'Valparaíso', 'Casablanca', 'Concón', 'Juan Fernández', 'Puchuncaví', 'Quintero',
            'Viña del Mar', 'Isla de Pascua', 'Los Andes', 'Calle Larga', 'Rinconada', 'San Esteban',
            'La Ligua', 'Cabildo', 'Papudo', 'Petorca', 'Zapallar', 'Quillota', 'La Calera', 'Hijuelas',
            'La Cruz', 'Nogales', 'San Antonio', 'Algarrobo', 'Cartagena', 'El Quisco', 'El Tabo',
            'Santo Domingo', 'San Felipe', 'Catemu', 'Llaillay', 'Panquehue', 'Putaendo', 'Santa María',
            'Quilpué', 'Limache', 'Olmué', 'Villa Alemana',
        ]],
        '13' => ['Metropolitana de Santiago', [
            'Santiago', 'Cerrillos', 'Cerro Navia', 'Conchalí', 'El Bosque', 'Estación Central',
            'Huechuraba', 'Independencia', 'La Cisterna', 'La Florida', 'La Granja', 'La Pintana',
            'La Reina', 'Las Condes', 'Lo Barnechea', 'Lo Espejo', 'Lo Prado', 'Macul', 'Maipú', 'Ñuñoa',
            'Pedro Aguirre Cerda', 'Peñalolén', 'Providencia', 'Pudahuel', 'Quilicura', 'Quinta Normal',
            'Recoleta', 'Renca', 'San Joaquín', 'San Miguel', 'San Ramón', 'Vitacura', 'Puente Alto',
            'Pirque', 'San José de Maipo', 'Colina', 'Lampa', 'Tiltil', 'San Bernardo', 'Buin',
            'Calera de Tango', 'Paine', 'Melipilla', 'Alhué', 'Curacaví', 'María Pinto', 'San Pedro',
            'Talagante', 'El Monte', 'Isla de Maipo', 'Padre Hurtado', 'Peñaflor',
        ]],
        '06' => ['Libertador General Bernardo O\'Higgins', [
            'Rancagua', 'Codegua', 'Coinco', 'Coltauco', 'Doñihue', 'Graneros', 'Las Cabras', 'Machalí',
            'Malloa', 'Mostazal', 'Olivar', 'Peumo', 'Pichidegua', 'Quinta de Tilcoco', 'Rengo',
            'Requínoa', 'San Vicente', 'Pichilemu', 'La Estrella', 'Litueche', 'Marchigüe', 'Navidad',
            'Paredones', 'San Fernando', 'Chépica', 'Chimbarongo', 'Lolol', 'Nancagua', 'Palmilla',
            'Peralillo', 'Placilla', 'Pumanque', 'Santa Cruz',
        ]],
        '07' => ['Maule', [
            'Talca', 'Constitución', 'Curepto', 'Empedrado', 'Maule', 'Pelarco', 'Pencahue', 'Río Claro',
            'San Clemente', 'San Rafael', 'Cauquenes', 'Chanco', 'Pelluhue', 'Curicó', 'Hualañé',
            'Licantén', 'Molina', 'Rauco', 'Romeral', 'Sagrada Familia', 'Teno', 'Vichuquén', 'Linares',
            'Colbún', 'Longaví', 'Parral', 'Retiro', 'San Javier', 'Villa Alegre', 'Yerbas Buenas',
        ]],
        '16' => ['Ñuble', [
            'Chillán', 'Bulnes', 'Chillán Viejo', 'El Carmen', 'Pemuco', 'Pinto', 'Quillón', 'San Ignacio',
            'Yungay', 'Quirihue', 'Cobquecura', 'Coelemu', 'Ninhue', 'Portezuelo', 'Ránquil', 'Treguaco',
            'San Carlos', 'Coihueco', 'Ñiquén', 'San Fabián', 'San Nicolás',
        ]],
        '08' => ['Biobío', [
            'Concepción', 'Coronel', 'Chiguayante', 'Florida', 'Hualqui', 'Lota', 'Penco',
            'San Pedro de la Paz', 'Santa Juana', 'Talcahuano', 'Tomé', 'Hualpén', 'Lebu', 'Arauco',
            'Cañete', 'Contulmo', 'Curanilahue', 'Los Álamos', 'Tirúa', 'Los Ángeles', 'Antuco',
            'Cabrero', 'Laja', 'Mulchén', 'Nacimiento', 'Negrete', 'Quilaco', 'Quilleco', 'San Rosendo',
            'Santa Bárbara', 'Tucapel', 'Yumbel', 'Alto Biobío',
        ]],
        '09' => ['La Araucanía', [
            'Temuco', 'Carahue', 'Cunco', 'Curarrehue', 'Freire', 'Galvarino', 'Gorbea', 'Lautaro',
            'Loncoche', 'Melipeuco', 'Nueva Imperial', 'Padre Las Casas', 'Perquenco', 'Pitrufquén',
            'Pucón', 'Saavedra', 'Teodoro Schmidt', 'Toltén', 'Vilcún', 'Villarrica', 'Cholchol', 'Angol',
            'Collipulli', 'Curacautín', 'Ercilla', 'Lonquimay', 'Los Sauces', 'Lumaco', 'Purén',
            'Renaico', 'Traiguén', 'Victoria',
        ]],
        '14' => ['Los Ríos', [
            'Valdivia', 'Corral', 'Lanco', 'Los Lagos', 'Máfil', 'Mariquina', 'Paillaco', 'Panguipulli',
            'La Unión', 'Futrono', 'Lago Ranco', 'Río Bueno',
        ]],
        '10' => ['Los Lagos', [
            'Puerto Montt', 'Calbuco', 'Cochamó', 'Fresia', 'Frutillar', 'Los Muermos', 'Llanquihue',
            'Maullín', 'Puerto Varas', 'Castro', 'Ancud', 'Chonchi', 'Curaco de Vélez', 'Dalcahue',
            'Puqueldón', 'Queilén', 'Quellón', 'Quemchi', 'Quinchao', 'Osorno', 'Puerto Octay',
            'Purranque', 'Puyehue', 'Río Negro', 'San Juan de la Costa', 'San Pablo', 'Chaitén',
            'Futaleufú', 'Hualaihué', 'Palena',
        ]],
        '11' => ['Aysén del General Carlos Ibáñez del Campo', [
            'Coyhaique', 'Lago Verde', 'Aysén', 'Cisnes', 'Guaitecas', 'Cochrane', 'O\'Higgins', 'Tortel',
            'Chile Chico', 'Río Ibáñez',
        ]],
        '12' => ['Magallanes y de la Antártica Chilena', [
            'Punta Arenas', 'Laguna Blanca', 'Río Verde', 'San Gregorio', 'Cabo de Hornos', 'Antártica',
            'Porvenir', 'Primavera', 'Timaukel', 'Natales', 'Torres del Paine',
        ]],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::REGIONES as $codigo => [$nombre, $comunas]) {
                $region = Region::updateOrCreate(['codigo' => (string) $codigo], ['nombre' => $nombre]);

                foreach ($comunas as $comuna) {
                    Comuna::updateOrCreate(['nombre' => $comuna], ['region_id' => $region->id]);
                }
            }
        });
    }
}
