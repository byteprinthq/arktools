import { Alert, Button, Card, Input, useNavigationBlocker } from '@pterodactyl/sdk';
import { useMutation } from '@tanstack/react-query';
import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useAgain, useApi, useRead, type Mod, type Mods as Data, type Restart } from './api';
import { Apply } from './Restart';
import { Field, Pending, Plain, toWrong } from './ui';
import { number, useWords } from './words';
import { sure } from './address';

/** A number typed, or the address of a Steam Workshop page that carries one. */
export const modNumber = (text: string): string | null => /^\s*(\d{1,12})\s*$/.exec(text)?.[1] ?? /steamcommunity\.com\/(?:sharedfiles|workshop)\/filedetails\/?\?(?:.*&)?id=(\d{1,12})/.exec(text)?.[1] ?? null;

export function Mods() {
    const { t, locale } = useWords();
    const api = useApi();
    const again = useAgain();
    const { data, error, refetch } = useRead<Data>('/mods', 'mods');
    const [draft, setDraft] = useState<Mod[] | null>(null);
    const [add, setAdd] = useState('');
    const [wrong, setWrong] = useState<string | null>(null);
    const [asking, setAsking] = useState(false);
    const act = useMutation({
        mutationFn: (restart: Restart | null) => api.put('/mods', { mods: list, restart }),
        onSuccess: () => {
            setAsking(false);
            setDraft(null);
            again();
        },
    });

    useNavigationBlocker(() => draft !== null && !!data && JSON.stringify(draft) !== JSON.stringify(data.mods), { confirm: sure(t('leave_page')) });
    if (!data) return <Pending error={error} again={refetch} />;
    const list = draft ?? data.mods;
    const changed = draft !== null && JSON.stringify(draft) !== JSON.stringify(data.mods);
    const reordered = draft !== null && draft.map((m) => m.id).join() !== data.mods.map((m) => m.id).join();
    const full = data.limit > 0 && list.length >= data.limit;
    const move = (from: number, to: number) => {
        const next = [...list];
        next.splice(to, 0, ...next.splice(from, 1));
        setDraft(next);
    };
    const put = () => {
        const id = modNumber(add);
        const why = !id ? t('mods.bad') : list.some((one) => one.id === id) ? t('mods.twice') : full ? t('stops.limit_mods', { count: data.limit }) : null;
        setWrong(why);
        if (why) return toWrong();
        setDraft([...list, { id: id!, name: '' }]);
        setAdd('');
    };
    const gone = data.mods.filter((one) => !list.some((other) => other.id === one.id));
    const fresh = list.filter((one) => !data.mods.some((other) => other.id === one.id));

    return (
        <div className='arktl-stack'>
            {data.ini && <Alert type='warning'>{t('mods.ini', { name: data.ini.join(', ') || t('overview.no_mods') })}</Alert>}
            {!data.has && <Card>{t('mods.no_variable')}</Card>}
            {data.has && (
                <Card>
                    <div className='arktl-head'>
                        <h3>{t('mods.title')}</h3>
                        <span className='arktl-quiet arktl-number'>{data.limit > 0 ? t('mods.of', { count: list.length, most: number(data.limit, locale) }) : t('overview.mod_count', { count: list.length })}</span>
                    </div>
                    <p className='arktl-quiet'>{t(`mods.about_${data.edition}`)}</p>
                    {list.length === 0 && <p className='arktl-none'>{t('mods.none')}</p>}
                    <ol className='arktl-rows arktl-long'>
                        {list.map((mod, n) => (
                            <li key={mod.id} className='arktl-row arktl-mod'>
                                <span className='arktl-place arktl-number'>{number(n + 1, locale)}</span>
                                <bdi className='arktl-id arktl-number'>{mod.id}</bdi>
                                <Input
                                    aria-label={t('mods.note', { name: mod.id })}
                                    placeholder={t('mods.note_hint')}
                                    value={mod.name}
                                    maxLength={60}
                                    disabled={!data.may}
                                    onChange={(event) => setDraft(list.map((one) => (one.id === mod.id ? { ...one, name: event.target.value } : one)))}
                                />
                                {data.may && (
                                    <span className='arktl-row-acts'>
                                        <Plain label={t('mods.up', { name: mod.id })} disabled={n === 0} onClick={() => move(n, n - 1)}>
                                            <ArrowUp aria-hidden />
                                        </Plain>
                                        <Plain label={t('mods.down', { name: mod.id })} disabled={n === list.length - 1} onClick={() => move(n, n + 1)}>
                                            <ArrowDown aria-hidden />
                                        </Plain>
                                        <Plain label={t('mods.remove', { name: mod.id })} onClick={() => setDraft(list.filter((one) => one.id !== mod.id))}>
                                            <Trash2 aria-hidden />
                                        </Plain>
                                    </span>
                                )}
                            </li>
                        ))}
                    </ol>
                    {data.may && (
                        <form
                            className='arktl-add'
                            onSubmit={(event) => {
                                event.preventDefault();
                                put();
                            }}
                        >
                            <Field label={t('mods.add')} help={t(`mods.add_help_${data.edition}`)} wrong={wrong}>
                                {(id, described) => <Input id={id} aria-describedby={described} value={add} dir='ltr' onChange={(event) => { setAdd(event.target.value); setWrong(null); }} />}
                            </Field>
                            <Button type='submit' isSecondary color='grey' className='arktl-text'>
                                {t('mods.put')}
                            </Button>
                        </form>
                    )}
                    {changed && (
                        <div className='arktl-pending'>
                            <span className='arktl-quiet'>{t('mods.unsaved')}</span>
                            <Button isSecondary color='grey' className='arktl-text' onClick={() => setDraft(null)}>
                                {t('mods.undo')}
                            </Button>
                            <Button
                                onClick={() => {
                                    act.reset();
                                    setAsking(true);
                                }}
                            >
                                {t('mods.save')}
                            </Button>
                        </div>
                    )}
                </Card>
            )}
            <Apply open={asking} title={t('mods.save')} go={t('mods.save')} running={data.state !== 'offline'} later pending={act.isPending} error={act.error} onClose={() => setAsking(false)} onGo={(restart) => act.mutate(restart)}>
                <ul className='arktl-changes'>
                    {fresh.map((one) => (
                        <li key={one.id}>{t('mods.added', { name: one.name || one.id })}</li>
                    ))}
                    {gone.map((one) => (
                        <li key={one.id}>{t('mods.removed', { name: one.name || one.id })}</li>
                    ))}
                    {reordered && fresh.length === 0 && gone.length === 0 && <li>{t('mods.reordered')}</li>}
                </ul>
                {gone.length > 0 && <p className='arktl-quiet'>{t('mods.removed_about')}</p>}
            </Apply>
        </div>
    );
}
