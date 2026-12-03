import { Bar, BarChart, CartesianGrid, Line, ComposedChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { money } from '@/lib/format';

export type ChartPoint = { label: string; value: number; value2?: number };

/** Bars for sales, optional line for profit. */
export function SalesChart({ data, valueLabel, value2Label, height = 260 }: { data: ChartPoint[]; valueLabel: string; value2Label?: string; height?: number }) {
    const hasSecond = data.some((d) => d.value2 !== undefined);

    return (
        <div style={{ height }} className="w-full">
            <ResponsiveContainer width="100%" height="100%">
                {hasSecond ? (
                    <ComposedChart data={data} margin={{ top: 8, right: 8, left: 0, bottom: 0 }}>
                        <CartesianGrid strokeDasharray="3 3" vertical={false} className="stroke-muted" />
                        <XAxis dataKey="label" tickLine={false} axisLine={false} fontSize={11} tickFormatter={(v: string) => v.slice(5)} />
                        <YAxis tickLine={false} axisLine={false} fontSize={11} width={56} />
                        <Tooltip formatter={(v) => money(Number(v))} />
                        <Bar dataKey="value" name={valueLabel} fill="#0a7d5a" radius={[3, 3, 0, 0]} isAnimationActive={false} />
                        <Line dataKey="value2" name={value2Label} stroke="#d97706" strokeWidth={2} dot={false} isAnimationActive={false} />
                    </ComposedChart>
                ) : (
                    <BarChart data={data} margin={{ top: 8, right: 8, left: 0, bottom: 0 }}>
                        <CartesianGrid strokeDasharray="3 3" vertical={false} className="stroke-muted" />
                        <XAxis dataKey="label" tickLine={false} axisLine={false} fontSize={11} />
                        <YAxis tickLine={false} axisLine={false} fontSize={11} width={56} />
                        <Tooltip formatter={(v) => money(Number(v))} />
                        <Bar dataKey="value" name={valueLabel} fill="#0a7d5a" radius={[3, 3, 0, 0]} isAnimationActive={false} />
                    </BarChart>
                )}
            </ResponsiveContainer>
        </div>
    );
}
