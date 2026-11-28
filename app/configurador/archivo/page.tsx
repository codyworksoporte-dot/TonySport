import AccountGate from '@/components/AccountGate';
import LegacyConfigurator from '@/components/pedido/LegacyConfigurator';
import {privateRobots} from '@/lib/search-indexing';
export const metadata = {robots: privateRobots};
export default function ArchivedConfiguratorPage() {return <AccountGate><LegacyConfigurator/></AccountGate>;}
