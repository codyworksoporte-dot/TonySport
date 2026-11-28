import type {Metadata} from 'next';
import CartExperience from '@/components/CartExperience';
import AccountGate from '@/components/AccountGate';
import {privateRobots} from '@/lib/search-indexing';
import './carrito.css';

export const metadata: Metadata = {title: 'Mi carrito', description: 'Tus equipos personalizados, con diseños, tallas y técnicas guardados para solicitar una cotización a Tony.', robots: privateRobots};
export default function CartPage() {return <AccountGate><CartExperience/></AccountGate>;}
