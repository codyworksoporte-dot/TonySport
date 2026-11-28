import PedidoFlow from '@/components/pedido/PedidoFlow';
import AccountGate from '@/components/AccountGate';
import {privateRobots} from '@/lib/search-indexing';
export const metadata = {robots: privateRobots};
export default function ConfiguratorPage() {return <AccountGate><PedidoFlow/></AccountGate>;}
