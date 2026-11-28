import Link from 'next/link';
import {notFound} from 'next/navigation';
import Icon from '@/components/Icon';
import {SHOP_PRODUCTS, shopCover} from '@/lib/shop';
import {shopItemHref} from '@/lib/collection-path';
import {DESIGN_ALBUMS} from '@/lib/scoped-collections';
import {albumOrderHref, canOrderAlbum} from '@/lib/pedido/album-design';
import {siteAsset} from '@/lib/asset-path';
import {whatsappLink} from '@/lib/site-links';
import './ficha.css';

const products = new Map(SHOP_PRODUCTS.filter(item => item.href === shopItemHref(item.id)).map(item => [String(item.id), item]));
type Props = {params: Promise<{id: string}>};
export const dynamicParams = false;
export const generateStaticParams = () => Array.from(products.keys(), id => ({id}));

export async function generateMetadata({params}: Props) {
  return {title: products.get((await params).id)?.name};
}

export default async function ShopItem({params}: Props) {
  const product = products.get((await params).id);
  if (!product) notFound();
  const cover = shopCover(product.id);
  const album = DESIGN_ALBUMS.find(item => item.id === product.id);
  const inquiry = whatsappLink(`Hola, Tony. Quisiera consultar la disponibilidad de ${product.name}, referencia ${product.id}.`);
  return <main id="contenido" className="tc-page"><div className="tc-wrap">
    <Link className="tc-back" href="/tienda"><Icon name="left"/>Tienda en línea</Link>
    <article className="shop-detail">
      <img src={cover ? siteAsset(cover) : product.image} alt={product.name} width="880" height="880" decoding="async" fetchPriority="high"/>
      <div><p>{product.group}</p><h1 className="tc-display">{product.name}</h1>
        {product.price !== null && <strong className="shop-detail-price">${product.price.toFixed(2)}</strong>}
        <div className="shop-detail-actions">
          {album && canOrderAlbum(album.categories) && <Link className="tc-btn tc-btn--lime" href={albumOrderHref(album.id, 1)}>Crear pedido con este diseño <Icon name="arrow"/></Link>}
          <a className="tc-btn tc-btn--wa" href={inquiry} target="_blank" rel="noopener noreferrer">Consultar disponibilidad <Icon name="whatsapp"/></a>
        </div>
      </div>
    </article>
  </div></main>;
}
