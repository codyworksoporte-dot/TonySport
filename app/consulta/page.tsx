import type {Metadata} from 'next';
import OrderLookup from '@/components/pages/OrderLookup';
import {privateRobots} from '@/lib/search-indexing';

export const metadata: Metadata = {
  title: 'Consulta tu pedido',
  robots: privateRobots,
  description: 'Consulta el estado de tu pedido Tony Sportswear con tu número de orden.',
};

export default function ConsultaPage() {
  return <OrderLookup/>;
}
