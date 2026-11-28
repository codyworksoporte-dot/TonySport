import {shopItemHref} from './collection-path';

// Implementos deportivos sold on tonysportselsalvador.com (category implementos-deportivos, 46 products,
// photos already local in /assets/colecciones). Names are cleaned for display; no prices are shown.
type Asset = `/assets/${string}`;
export type ImplementFamily = { id: string; name: string; cover: Asset };
export type Implement = { id: number; name: string; family: string; image: Asset; href: string };

export const IMPLEMENT_FAMILIES: ImplementFamily[] = [
  { id: 'balones', name: 'Balones de fútbol', cover: '/assets/productos/implementos/balones.webp' },
  { id: 'futsal', name: 'Fútbol sala', cover: '/assets/productos/implementos/futsal.webp' },
  { id: 'baloncesto', name: 'Baloncesto', cover: '/assets/productos/implementos/baloncesto.webp' },
  { id: 'guantes', name: 'Guantes de portero', cover: '/assets/productos/implementos/guantes.webp' },
  { id: 'espinilleras', name: 'Espinilleras', cover: '/assets/productos/implementos/espinilleras.webp' },
  { id: 'beisbol', name: 'Béisbol', cover: '/assets/productos/implementos/beisbol.webp' },
  { id: 'mallas', name: 'Mallas', cover: '/assets/productos/implementos/mallas.webp' },
  { id: 'accesorios', name: 'Accesorios', cover: '/assets/productos/implementos/accesorios.webp' },
];

const rows: [number, string, string][] = [
  [33917, 'Balón Mikasa N.º 5 original', 'balones'],
  [33907, 'Balón Gola Wardo N.º 5', 'balones'],
  [33905, 'Balón Gola Thermonova Pro N.º 5', 'balones'],
  [33903, 'Balón Calcio peso muerto', 'balones'],
  [32542, 'Balón Molten de cuero N.º 4', 'balones'],
  [32540, 'Balón Molten', 'balones'],
  [32538, 'Balón Mikasa N.º 3', 'balones'],
  [32307, 'Balón Gola Calcio N.º 5', 'balones'],
  [32258, 'Balón Thermo réplica N.º 5', 'balones'],
  [32255, 'Balón Mundialista N.º 5', 'balones'],
  [28906, 'Balón Milan Thermo Pro N.º 5', 'balones'],
  [26371, 'Balón Milan Roma N.º 4 y N.º 5', 'balones'],
  [26365, 'Balón Mikasa réplica N.º 5', 'balones'],
  [35083, 'Balón Lanzera', 'balones'],
  [35212, 'Balón Milan Premier Futsal N.º 4', 'futsal'],
  [35066, 'Balón Gola Thermo Futsal', 'futsal'],
  [35062, 'Balón Milan Thermo Pro Futsal N.º 4', 'futsal'],
  [26364, 'Balón Mikasa N.º 4 fútbol sala', 'futsal'],
  [35064, 'Balón Milan BKB N.º 7 tradicional', 'baloncesto'],
  [32554, 'Balón Spalding Graffiti', 'baloncesto'],
  [32513, 'Balón Molten BKB', 'baloncesto'],
  [26366, 'Balón Milan N.º 7 baloncesto', 'baloncesto'],
  [26346, 'Pelota Spalding mini', 'baloncesto'],
  [34211, 'Guantes Gola', 'guantes'],
  [33408, 'Guantes Kappa', 'guantes'],
  [28950, 'Guantes profesionales Rinat', 'guantes'],
  [28947, 'Guantes profesionales Lotto', 'guantes'],
  [26362, 'Guantes Milan GoPro Hybrid', 'guantes'],
  [26361, 'Guantes Milan Spider Venom', 'guantes'],
  [26360, 'Guantes Milan Chimera blancos', 'guantes'],
  [25908, 'Guantes profesionales Lanzera', 'guantes'],
  [35076, 'Espinilleras Milan Sports', 'espinilleras'],
  [35074, 'Espinilleras Aviva', 'espinilleras'],
  [26363, 'Espinilleras Milan de colores', 'espinilleras'],
  [26368, 'Pelota de béisbol Milan de hule', 'beisbol'],
  [26367, 'Pelota de béisbol Milan', 'beisbol'],
  [26359, 'Guante de béisbol', 'beisbol'],
  [26356, 'Bate de béisbol de madera', 'beisbol'],
  [35087, 'Malla oficial de fútbol', 'mallas'],
  [35085, 'Malla de fútbol sala', 'mallas'],
  [26358, 'Conos circulares Milan', 'accesorios'],
  [26355, 'Silbato de hierro cromado', 'accesorios'],
  [26354, 'Silbato de plástico', 'accesorios'],
  [26357, 'Bomba de mano Milan', 'accesorios'],
  [35072, 'Aguja para inflar balones', 'accesorios'],
  [35070, 'Sellador de balón', 'accesorios'],
];

export const IMPLEMENTS: Implement[] = rows.map(([id, name, family]) => ({ id, name, family, image: `/assets/colecciones/${id}.webp`, href: shopItemHref(id) }));
export const implementsOf = (family: string) => IMPLEMENTS.filter(item => item.family === family);
export const IMPLEMENTS_PAGE = '/implementos';
