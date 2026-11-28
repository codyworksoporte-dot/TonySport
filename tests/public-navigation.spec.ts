import {expect, test} from '@playwright/test';
import {SHOP_PRODUCTS} from '../lib/shop';
import {IMPLEMENTS} from '../lib/implements';
import {DESIGN_ALBUMS} from '../lib/scoped-collections';

test('todas las fichas de tienda e implementos tienen una ruta propia publicada',()=>{
  const albums=new Set(DESIGN_ALBUMS.filter(item=>item.imageCount>1).map(item=>item.id));
  const pages=new Set(['/configurador',...SHOP_PRODUCTS.map(({id})=>albums.has(id)?'/colecciones/album-'+id:'/tienda/'+id)]);
  for (const item of [...SHOP_PRODUCTS,...IMPLEMENTS]) expect(pages.has(item.href),item.name+' → '+item.href).toBe(true);
});

test('las secciones públicas enlazan sus propias páginas y mantienen la consulta de pedidos',async({request})=>{
  test.setTimeout(120_000);
  for(const route of ['/', '/calidad','/comunidad','/rse','/patrocinio','/tiendas','/promociones','/implementos/todos','/tienda/35072','/colecciones/disenos-del-mundial-2026']){
    const response=await request.get(route);
    expect(response.ok(),route).toBe(true);
    const html=await response.text();
    const links=[...html.matchAll(/<a\b[^>]*\bhref="(https?:\/\/(?:www\.)?tonysportselsalvador\.com[^"]*)"/ig)].map(match=>new URL(match[1]).pathname);
    expect([...new Set(links.filter(path=>path!=='/sistema/consulta_ts/'))],route).toEqual([]);
  }
});
