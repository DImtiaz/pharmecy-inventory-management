import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Page, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { SearchInput } from '@/components/search-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types/models';

type Item = { id: number; name: string; medicines_count: number };

type Props = {
    type: 'manufacturers' | 'categories';
    items: Paginated<Item>;
    filters: { q: string };
};

export default function Lookups({ type, items, filters }: Props) {
    const t = useT();
    const title = type === 'manufacturers' ? t('Manufacturers') : t('Categories');
    const form = useForm({ name: '' });
    const [editing, setEditing] = useState<Item | null>(null);
    const [editName, setEditName] = useState('');

    const add = (e: FormEvent) => {
        e.preventDefault();
        form.post(`/lookups/${type}`, { onSuccess: () => form.reset(), preserveScroll: true });
    };

    return (
        <Page>
            <Head title={title} />
            <PageHeader title={title} />
            <form onSubmit={add} className="flex max-w-md items-start gap-2">
                <div className="flex-1">
                    <Input placeholder={t('Name')} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <InputError message={form.errors.name} />
                </div>
                <Button type="submit" disabled={form.processing}>{t('Add')}</Button>
            </form>
            <SearchInput value={filters.q} placeholder={t('Search')} />
            <div className="max-w-2xl rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Name')}</TableHead>
                            <TableHead className="text-right">{t('Medicines')}</TableHead>
                            <TableHead />
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {items.data.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell>
                                    {editing?.id === item.id ? (
                                        <Input
                                            value={editName}
                                            autoFocus
                                            onChange={(e) => setEditName(e.target.value)}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter') {
                                                    router.put(`/lookups/${type}/${item.id}`, { name: editName }, { preserveScroll: true, onSuccess: () => setEditing(null) });
                                                }

                                                if (e.key === 'Escape') {
                                                    setEditing(null);
                                                }
                                            }}
                                        />
                                    ) : (
                                        item.name
                                    )}
                                </TableCell>
                                <TableCell className="text-right">{item.medicines_count}</TableCell>
                                <TableCell className="text-right">
                                    <Button variant="ghost" size="icon" aria-label={t('Edit')} onClick={() => { setEditing(item); setEditName(item.name); }}>
                                        <Pencil />
                                    </Button>
                                    <ConfirmDialog
                                        title={t('Delete :name?', { name: item.name })}
                                        trigger={
                                            <Button variant="ghost" size="icon" aria-label={t('Delete')}>
                                                <Trash2 />
                                            </Button>
                                        }
                                        onConfirm={() => router.delete(`/lookups/${type}/${item.id}`, { preserveScroll: true })}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <Pagination page={items} />
        </Page>
    );
}

Lookups.layout = {
    breadcrumbs: [{ title: 'Medicines', href: '/medicines' }],
};
