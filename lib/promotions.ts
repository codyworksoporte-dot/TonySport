// PROMOCIONES. Every entry is a real Tony campaign published on tonysportselsalvador.com, newest first.
// They are past campaigns: mark one `current: true` (and set `until`) only when Tony confirms it is running.
import {whatsappLink} from '@/lib/site-links';

type Asset = `/assets/${string}`;
export type Promotion = {
  id: string; title: string; when: string; image: Asset;
  href: string;
  current?: boolean; until?: string;
};

export const PROMOTIONS: Promotion[] = [
  { id: 'precios-patrios', title: 'Precios Patrios', when: 'Septiembre 2026', image: '/assets/promociones/precios-patrios/cartel-movil.webp', href: '/colecciones/promo-inicio-de-ano' },
  { id: 'black-week', title: 'Black Week', when: 'Noviembre 2025', image: '/assets/promociones/black-week/cartel.webp', href: '/colecciones/black-november' },
  { id: 'halloween', title: 'Halloween Tony', when: 'Octubre 2025', image: '/assets/promociones/halloween/cartel.webp', href: '/colecciones/promociones-2' },
  { id: 'implementos-fin-de-ano', title: 'Implementos de fin de año', when: 'Diciembre 2024', image: '/assets/promociones/implementos-fin-de-ano/cartel.webp', href: '/colecciones/album-35122' },
  { id: 'navidad', title: 'Promoción de Navidad', when: 'Diciembre 2024', image: '/assets/promociones/navidad/cartel.webp', href: '/colecciones/promo-navidad' },
];

export const CURRENT_PROMOTIONS = PROMOTIONS.filter(promo => promo.current);
export const PROMOTIONS_PAGE = '/promociones';
export const PROMO_QUESTION = 'Hola, Tony. ¿Qué promociones tienen vigentes?';
export const BLACK_FRIDAY = {
  id: 'black-friday',
  image: '/assets/portadas/black-friday.webp',
  dates: 'Del 23 al 30 de noviembre de 2026',
  contact: whatsappLink('Hola, Tony. Quisiera consultar qué productos están incluidos en la promoción de Black Friday del 30%.'),
} as const;
