import type {MetadataRoute} from 'next';
import {officialPublication} from '@/lib/search-indexing';

export const dynamic = 'force-static';
export default function robots(): MetadataRoute.Robots {
  return {rules: officialPublication
    ? {userAgent: '*', allow: '/', disallow: ['/pedido-api/', '/mockup-web/', '/mockup-prueba/', '/sistema/']}
    : {userAgent: '*', disallow: '/'}};
}
