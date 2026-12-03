import { Link } from '@inertiajs/react';
import {
    Activity,
    DatabaseBackup,
    MessageSquareText,
    BarChart3,
    Boxes,
    ClipboardList,
    LayoutGrid,
    ListRestart,
    Pill,
    Receipt,
    ScanBarcode,
    Settings,
    ShoppingCart,
    Truck,
    UserCog,
    Users,
    CalendarClock,
    ClipboardCheck,
    PackageMinus,
    Undo2,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavGroup } from '@/types';

const navGroups: NavGroup[] = [
    {
        title: 'Sell',
        items: [
            { title: 'Dashboard', href: '/dashboard', icon: LayoutGrid },
            { title: 'POS', href: '/pos', icon: ScanBarcode },
            { title: 'Sales', href: '/sales', icon: Receipt },
            { title: 'Customers', href: '/customers', icon: Users },
            {
                title: 'Customer returns',
                href: '/customer-returns',
                icon: Undo2,
            },
        ],
    },
    {
        title: 'Inventory',
        items: [
            { title: 'Medicines', href: '/medicines', icon: Pill },
            { title: 'Stock', href: '/stock', icon: Boxes },
            { title: 'Expiry', href: '/expiry', icon: CalendarClock },
            {
                title: 'Purchases',
                href: '/purchases',
                icon: ShoppingCart,
                ownerOnly: true,
            },
            {
                title: 'Suppliers',
                href: '/suppliers',
                icon: Truck,
                ownerOnly: true,
            },
            {
                title: 'Supplier returns',
                href: '/supplier-returns',
                icon: PackageMinus,
                ownerOnly: true,
            },
            {
                title: 'Adjustments',
                href: '/adjustments',
                icon: ListRestart,
                ownerOnly: true,
            },
            {
                title: 'Stock count',
                href: '/stock-counts',
                icon: ClipboardCheck,
                ownerOnly: true,
            },
            {
                title: 'Reorder list',
                href: '/reorder',
                icon: ClipboardList,
                ownerOnly: true,
            },
        ],
    },
    {
        title: 'Admin',
        items: [
            {
                title: 'Reports',
                href: '/reports',
                icon: BarChart3,
                ownerOnly: true,
            },
            { title: 'Users', href: '/users', icon: UserCog, ownerOnly: true },
            {
                title: 'Shop settings',
                href: '/shop-settings',
                icon: Settings,
                ownerOnly: true,
            },
            {
                title: 'Activity log',
                href: '/activity',
                icon: Activity,
                ownerOnly: true,
            },
            {
                title: 'SMS log',
                href: '/sms-logs',
                icon: MessageSquareText,
                ownerOnly: true,
            },
            {
                title: 'Backups',
                href: '/backups',
                icon: DatabaseBackup,
                ownerOnly: true,
            },
        ],
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain groups={navGroups} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
