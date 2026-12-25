import { Button, Card, Input, Select, toast, useNavigationBlocker } from '@pterodactyl/sdk';
import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { useAgain, useApi, useRead, type Rates as Data, type Restart } from './api';
import { Apply } from './Restart';
import { Choice, Field, Pending, toWrong } from './ui';
import { exactly, when, useWords } from './words';
import { sure } from './address';

const hours = [3, 6, 12, 24, 48, 72, 168];
const valid = (value: string) => /^\d{1,4}(\.\d{1,3})?$/.test(value) && Number(value) >= 0.01 && Number(value) <= 1000;
/** A value that is not in the file is the game's own: 1. */
const same = (a: string | null, b: string) => Number(a ?? '1') === Number(b);

/** The game writes its values with six places: 1.000000 reads 1.0 here. */
const tidy = (now: string | null) => (now !== null && /^\d+\.\d{4,}$/.test(now) ? now.replace(/0+$/, '').replace(/\.$/, '.0') : now);

export function Rates() {
    const { t, locale } = useWords();
    const api = useApi();
    const again = useAgain();
    const { data, error, refetch } = useRead<Data>('/rates', 'rates');
    const [preset, setPreset] = useState<string>('');
    const [typed, setTyped] = useState<Record<string, string>>({});
    const [length, setLength] = useState('0');
    const [asking, setAsking] = useState<'apply' | 'end' | null>(null);
    const done = () => {
        setAsking(null);
        setPreset('');
        setTyped({});
        again();
    };
    const act = useMutation({
        mutationFn: (restart: Restart | null) => api.post('/rates', { values: Object.fromEntries(changes.map((one) => [one.name, one.to])), hours: Number(length) || null, restart }),
        onSuccess: done,
    });
    const end = useMutation({
        mutationFn: (restart: Restart | null) => api.post<{ later?: boolean }>('/event/end', { restart }),
        onSuccess: (answer) => {
            if (answer.later) toast.success(t('rates.end_later'));
            done();
        },
    });
    const keep = useMutation({
        mutationFn: () => api.del('/event'),
        onSuccess: () => {
            toast.success(t('rates.kept'));
            again();
        },
    });

    useNavigationBlocker(Object.keys(typed).length > 0, { confirm: sure(t('leave_page')) });
    if (!data) return <Pending error={error} again={refetch} />;
    const running = data.state !== 'offline';
    const value = (name: string, now: string | null) => typed[name] ?? data.presets[preset]?.[name] ?? now ?? '1.0';
    const rates = data.rates.map((one) => ({ ...one, now: tidy(one.now) }));
    const changes = rates.map((one) => ({ name: one.name, from: one.now ?? '1.0', to: value(one.name, one.now), changed: !same(one.now, value(one.name, one.now)) })).filter((one) => one.changed);
    const bad = changes.some((one) => !valid(one.to));
    const event = data.event;

    return (
        <div className='arktl-stack'>
            {event?.status === 'waiting' && event.due && (
                <Card>
                    <div className='arktl-row'>
                        <div className='arktl-row-text'>
                            <span className='arktl-row-name'>{t('rates.running', { when: when(event.due, locale) })}</span>
                            <span className='arktl-quiet'>{t('rates.running_about', { when: exactly(event.due, locale) })}</span>
                        </div>
                        {data.may && (
                            <span className='arktl-row-acts'>
                                <Button isSecondary color='grey' className='arktl-text' isLoading={keep.isPending} onClick={() => keep.mutate()}>
                                    {t('rates.keep')}
                                </Button>
                                <Button
                                    onClick={() => {
                                        end.reset();
                                        setAsking('end');
                                    }}
                                >
                                    {t('rates.end')}
                                </Button>
                            </span>
                        )}
                    </div>
                </Card>
            )}
            <Card>
                <div className='arktl-stack'>
                    <div className='arktl-presets'>
                    <Choice
                        label={t('rates.presets')}
                        value={preset}
                        onChange={(next) => {
                            setPreset(next);
                            setTyped({});
                        }}
                        options={Object.keys(data.presets).map((name) => ({ value: name, label: t(`rates.preset.${name}`), about: t(`rates.preset.${name}_about`), disabled: !data.may }))}
                    />
                    </div>
                    <table className='arktl-rates'>
                        <thead>
                            <tr>
                                <th scope='col'>{t('rates.rate')}</th>
                                <th scope='col'>{t('rates.now')}</th>
                                <th scope='col'>{t('rates.new')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {rates.map((one) => {
                                const next = value(one.name, one.now);
                                const changed = !same(one.now, next);
                                return (
                                    <tr key={one.name} data-changed={changed || undefined}>
                                        <th scope='row'>
                                            <span id={`arktl-rate-${one.name}`}>{t(`rates.name.${one.name}`)}</span>
                                            <span className='arktl-quiet'>{one.start ? t('rates.in_start', { name: one.start }) : t(`rates.hint.${one.name}`)}</span>
                                        </th>
                                        <td className='arktl-number'>
                                            <bdi>{one.now ?? '1.0'}</bdi>
                                        </td>
                                        <td>
                                            <Input aria-labelledby={`arktl-rate-${one.name}`} aria-invalid={(changed && !valid(next)) || undefined} inputMode='decimal' dir='ltr' value={next} disabled={!data.may} onChange={(e) => setTyped({ ...typed, [one.name]: e.target.value.replace(',', '.') })} />
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                    {data.may && (
                        <div className='arktl-pending'>
                            {data.events && !event && (
                                <Field label={t('rates.how_long')}>
                                    {(id) => <Select id={id} value={length} onChange={(next) => setLength(String(next))} options={[{ value: '0', label: t('rates.for_good') }, ...hours.map((h) => ({ value: String(h), label: t('rates.hours', { count: h }) }))]} />}
                                </Field>
                            )}
                            <Button
                                disabled={changes.length === 0 || !!event}
                                onClick={() => {
                                    if (bad) return toWrong();
                                    act.reset();
                                    setAsking('apply');
                                }}
                            >
                                {t('rates.apply')}
                            </Button>
                            {bad && <p className='arktl-wrong' role='alert'>{t('stops.rate')}</p>}
                            {event && <p className='arktl-quiet'>{t('stops.event_runs')}</p>}
                        </div>
                    )}
                </div>
            </Card>
            <Apply open={asking === 'apply'} title={t('rates.apply')} go={t('rates.apply')} running={running} pending={act.isPending} error={act.error} onClose={() => setAsking(null)} onGo={(restart) => act.mutate(restart)}>
                <ul className='arktl-changes'>
                    {changes.map((one) => (
                        <li key={one.name}>
                            <span>{t(`rates.name.${one.name}`)}</span>
                            <span className='arktl-number'>{t('rates.from_to', { from: one.from, to: one.to })}</span>
                        </li>
                    ))}
                </ul>
                {Number(length) > 0 && <p>{t('rates.event_about', { when: exactly(new Date(Date.now() + Number(length) * 3_600_000).toISOString(), locale) })}</p>}
            </Apply>
            <Apply open={asking === 'end'} title={t('rates.end')} go={t('rates.end')} running={running} pending={end.isPending} error={end.error} onClose={() => setAsking(null)} onGo={(restart) => end.mutate(restart)}>
                <p>{t('rates.end_about')}</p>
            </Apply>
        </div>
    );
}
