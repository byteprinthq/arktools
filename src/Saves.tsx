import { Button, Card, Checkbox, toast, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQuery } from '@tanstack/react-query';
import { useId, useState } from 'react';
import { useAgain, useApi, useRead, type Job, type Restart, type Saves as Data, type Sort } from './api';
import { Apply } from './Restart';
import { Pending, Sure, Wrong } from './ui';
import { exactly, number, useWords } from './words';

const kinds = ['world', 'copy', 'character', 'tribe', 'other'] as const;

const sizes = (bytes: number, locale: string) => {
    const [value, unit] = bytes >= 1_073_741_824 ? ([bytes / 1_073_741_824, 'gigabyte'] as const) : bytes >= 1_048_576 ? ([bytes / 1_048_576, 'megabyte'] as const) : ([Math.max(bytes / 1024, bytes ? 1 : 0), 'kilobyte'] as const);
    return new Intl.NumberFormat(locale, { style: 'unit', unit, maximumFractionDigits: unit === 'gigabyte' ? 1 : 0 }).format(value);
};

/** Files as one line per sort: what, how many, how big; the first names behind it. */
function Sorts({ files }: { files: Sort[] }) {
    const { t, locale } = useWords();
    if (files.length === 0) return <p className='arktl-quiet'>{t('saves.nothing')}</p>;
    return (
        <div>
            {kinds.map((kind) => {
                const some = files.find((one) => one.kind === kind);
                if (!some) return null;
                return (
                    <details key={kind} className='arktl-more'>
                        <summary>
                            {t(`saves.kind.${kind}`)}
                            <span className='arktl-quiet arktl-number'>{t('saves.found', { count: some.count, size: sizes(some.size, locale) })}</span>
                        </summary>
                        <ul className='arktl-files arktl-long'>
                            {some.files.map((one) => (
                                <li key={one.path}>
                                    <bdi>{one.path}</bdi>
                                    <span>{sizes(one.size, locale)}</span>
                                </li>
                            ))}
                        </ul>
                        {some.count > some.files.length && <p className='arktl-quiet'>{t('saves.more', { count: some.count - some.files.length })}</p>}
                    </details>
                );
            })}
        </div>
    );
}

export function Saves() {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const again = useAgain();
    const console = useServerPermission('control.console');
    const restarts = useServerPermission('ext.arktools.restart');
    const { data, error, refetch } = useRead<Data>('/saves', 'saves');
    const [wipe, setWipe] = useState<{ kind: 'whole' | 'map'; map: string | null } | null>(null);
    const [people, setPeople] = useState(false);
    const [wild, setWild] = useState(false);
    const [back, setBack] = useState<Job | null>(null);
    const [forget, setForget] = useState<Job | null>(null);
    const box = useId();
    const look = useQuery({
        queryKey: api.key('saves', 'look', wipe?.kind ?? '', wipe?.map ?? '', String(people)),
        queryFn: () => api.get<{ goes: Sort[]; stays: Sort[] }>(`/saves/look?${new URLSearchParams({ kind: wipe!.kind, map: wipe!.map ?? '', people: people ? '1' : '0' })}`),
        enabled: wipe !== null,
        gcTime: 0,
        retry: false,
    });
    const done = () => {
        setWipe(null);
        setBack(null);
        setForget(null);
        setWild(false);
        again();
    };
    const go = useMutation({ mutationFn: (restart: Restart | null) => api.post('/wipe', { ...wipe, people, restart }), onSuccess: done });
    const restore = useMutation({ mutationFn: (restart: Restart | null) => api.post(`/saves/${back!.id}/back`, { restart }), onSuccess: done });
    const drop = useMutation({ mutationFn: () => api.del(`/saves/${forget!.id}`), onSuccess: done });
    const creatures = useMutation({
        mutationFn: () => api.post('/saves/wild'),
        onSuccess: () => {
            toast.success(t('saves.wild_done'));
            done();
        },
    });
    const save = useMutation({ mutationFn: () => api.post('/saves/now'), onSuccess: () => toast.success(t('overview.saved')), onError: (failed) => toast.error(problem(failed)) });

    if (!data) return <Pending error={error} again={refetch} />;
    const running = data.state === 'running';
    const name = (map: string) => map;
    const own = data.worlds.some((one) => one.folder.toLowerCase() === wipe?.map?.toLowerCase());
    const worlds = data.maps.map((map) => {
        const files = data.worlds.filter((one) => one.map === map);
        const world = files.find((one) => one.kind === 'world');
        return { map, size: files.reduce((sum, one) => sum + one.size, 0), changed: world?.changed ?? '', copies: files.filter((one) => one.kind === 'copy').length };
    });
    const open = (next: { kind: 'whole' | 'map'; map: string | null }) => {
        go.reset();
        setPeople(false);
        setWipe(next);
    };

    return (
        <div className='arktl-two'>
            <div className='arktl-stack'>
                <Card>
                    <div className='arktl-head'>
                        <h3>{t('saves.worlds')}</h3>
                        {restarts && console && (
                            <Button isSecondary color='grey' className='arktl-text' disabled={!running} isLoading={save.isPending} onClick={() => save.mutate()}>
                                {t('overview.save')}
                            </Button>
                        )}
                    </div>
                    {worlds.length === 0 && <p className='arktl-none'>{t('saves.none')}</p>}
                    <ul className='arktl-rows'>
                        {worlds.map((one) => (
                            <li key={one.map} className='arktl-row'>
                                <div className='arktl-row-text'>
                                    <span className='arktl-row-name'>
                                        <bdi>{name(one.map!)}</bdi>
                                        {one.map === data.map && <span className='arktl-quiet'>{t('maps.now')}</span>}
                                    </span>
                                    <span className='arktl-quiet arktl-number'>
                                        {t('saves.world_about', { size: sizes(one.size, locale), count: one.copies, when: one.changed ? exactly(one.changed, locale) : '' })}
                                    </span>
                                </div>
                                {data.may && (
                                    <Button isSecondary color='grey' className='arktl-text' onClick={() => open({ kind: 'map', map: one.map })}>
                                        {t('saves.wipe_map')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </Card>
                <Card>
                    <h3 className='arktl-title'>{t('saves.what')}</h3>
                    <Sorts files={data.files} />
                </Card>
            </div>
            <div className='arktl-stack'>
                {data.may && (
                    <Card>
                        <h3 className='arktl-title'>{t('saves.fresh')}</h3>
                        <ul className='arktl-rows'>
                            <li className='arktl-row'>
                                <div className='arktl-row-text'>
                                    <span className='arktl-row-name'>{t('saves.wild')}</span>
                                    <span className='arktl-quiet'>{t('saves.wild_about')}</span>
                                </div>
                                <Button isSecondary color='grey' className='arktl-text' disabled={!running || !console} onClick={() => { creatures.reset(); setWild(true); }}>
                                    {t('saves.wild_go')}
                                </Button>
                            </li>
                            <li className='arktl-row'>
                                <div className='arktl-row-text'>
                                    <span className='arktl-row-name'>{t('saves.whole')}</span>
                                    <span className='arktl-quiet'>{t('saves.whole_about')}</span>
                                </div>
                                <Button color='red' disabled={data.files.length === 0} onClick={() => open({ kind: 'whole', map: null })}>
                                    {t('saves.whole_go')}
                                </Button>
                            </li>
                        </ul>
                    </Card>
                )}
                <Card>
                    <h3 className='arktl-title'>{t('saves.old')}</h3>
                    <p className='arktl-quiet'>{t('saves.old_about', { count: data.copies, days: number(data.days, locale) })}</p>
                    {data.wipes.length === 0 && <p className='arktl-none'>{t('saves.old_none')}</p>}
                    <ul className='arktl-rows'>
                        {data.wipes.map((job) => (
                            <li key={job.id} className='arktl-row'>
                                <div className='arktl-row-text'>
                                    <span className='arktl-row-name'>
                                        {job.kind === 'back' ? t('saves.before_back') : job.about.whole ? t('saves.was_whole') : t('saves.was_map', { name: job.about.name ?? '' })}
                                    </span>
                                    <span className='arktl-quiet'>{exactly(job.at, locale)}</span>
                                </div>
                                {data.may && (
                                    <span className='arktl-row-acts'>
                                        <Button isSecondary color='grey' className='arktl-text' onClick={() => { restore.reset(); setBack(job); }}>
                                            {t('saves.back')}
                                        </Button>
                                        <Button isSecondary color='grey' className='arktl-text' onClick={() => { drop.reset(); setForget(job); }}>
                                            {t('saves.delete')}
                                        </Button>
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
            <Apply open={wipe !== null} danger title={wipe?.kind === 'whole' ? t('saves.whole') : t('saves.wipe_of', { name: wipe?.map ?? '' })} go={t('saves.wipe_go')} running={data.state !== 'offline'} pending={go.isPending} error={go.error} disabled={!look.data || look.data.goes.length === 0} onClose={() => setWipe(null)} onGo={(restart) => go.mutate(restart)}>
                {wipe?.kind === 'map' && own && (
                    <div className='arktl-tick'>
                        <Checkbox id={box} checked={people} onChange={(on) => setPeople(!!on)} />
                        <div>
                            <label htmlFor={box}>{t('saves.with_people')}</label>
                        </div>
                    </div>
                )}
                <Wrong error={look.error} />
                {!look.data ? (
                    <p className='arktl-quiet'>{t('overview.asking')}</p>
                ) : (
                    <>
                        <h4 className='arktl-sub'>{t('saves.goes')}</h4>
                        <Sorts files={look.data.goes} />
                        <h4 className='arktl-sub'>{t('saves.stays')}</h4>
                        <Sorts files={look.data.stays} />
                        <p className='arktl-quiet'>{t('saves.safe')}</p>
                        {data.cluster && <p className='arktl-quiet'>{t('saves.cluster')}</p>}
                    </>
                )}
            </Apply>
            <Apply open={back !== null} title={t('saves.back')} go={t('saves.back')} running={data.state !== 'offline'} pending={restore.isPending} error={restore.error} onClose={() => setBack(null)} onGo={(restart) => restore.mutate(restart)}>
                <p>{t('saves.back_about')}</p>
            </Apply>
            <Sure open={forget !== null} title={t('saves.delete')} go={t('saves.delete')} pending={drop.isPending} error={drop.error} onClose={() => setForget(null)} onGo={() => drop.mutate()}>
                {t('saves.delete_about')}
            </Sure>
            <Sure open={wild} title={t('saves.wild')} go={t('saves.wild_go')} pending={creatures.isPending} error={creatures.error} onClose={() => setWild(false)} onGo={() => creatures.mutate()}>
                {t('saves.wild_ask')}
            </Sure>
        </div>
    );
}
