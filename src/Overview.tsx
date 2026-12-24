import { Button, Card, toast, useServerPermission } from '@pterodactyl/sdk';
import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { useAgain, useApi, useRead, type Online, type Overview as Data } from './api';
import type { Go } from './Page';
import { Apply } from './Restart';
import { Dot, Fact, Pending, Wrong } from './ui';
import { exactly, when, useWords } from './words';

/** Where a warning is solved. */
const fix: Record<string, string> = { whitelist_empty: 'people', mods_differ: 'mods', cluster: 'cluster', event_stuck: 'rates', rate_in_start: 'rates' };

const times = [['06:00', 'morning'], ['12:00', 'noon'], ['18:00', 'evening'], ['00:00', 'night']] as const;

export function Overview({ go }: { go: Go }) {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const again = useAgain();
    const console = useServerPermission('control.console');
    const restarts = useServerPermission('ext.arktools.restart');
    const sees = useServerPermission('ext.arktools.people');
    const starts = useServerPermission('control.start');
    const power = useServerPermission('control.stop') && starts;
    const { data, error, refetch } = useRead<Data>('/overview', 'overview', () => 20_000);
    const running = data?.state === 'running';
    const online = useRead<Online>('/people/online', 'online', () => 60_000);
    const [asking, setAsking] = useState(false);
    const quick = useMutation({
        mutationFn: ({ path, body }: { path: string; body?: unknown; say: string }) => api.post(path, body),
        onSuccess: (_, what) => toast.success(what.say),
        onError: (failed) => toast.error(problem(failed)),
    });
    const restart = useMutation({
        mutationFn: (how: unknown) => api.post('/restart', { restart: how }),
        onSuccess: () => {
            setAsking(false);
            again();
        },
    });

    if (!data) return <Pending error={error} again={refetch} />;
    const state = ['running', 'offline', 'starting', 'stopping'].includes(data.state) ? data.state : 'offline';

    return (
        <div className='arktl-two'>
            <div className='arktl-stack'>
                <Card>
                    <div className='arktl-head'>
                        <h3>
                            <Dot tone={state === 'running' ? 'good' : state === 'offline' ? 'off' : 'busy'} />
                            {t(`state.${state}`)}
                        </h3>
                        <span className='arktl-quiet'>{t(`edition.${data.edition}`)}</span>
                    </div>
                    <dl className='arktl-facts'>
                        <Fact name={t('overview.map')}>
                            <button type='button' className='arktl-link' onClick={() => go('map')}>
                                <bdi>{data.map.title ?? (data.map.name || t('overview.unknown'))}</bdi>
                            </button>
                        </Fact>
                        <Fact name={t('overview.players')}>
                            {!running ? (
                                t('overview.off')
                            ) : !sees || !console ? (
                                t('overview.no_right')
                            ) : online.data?.players ? (
                                <button type='button' className='arktl-link arktl-number' onClick={() => go('people')}>
                                    {t('overview.online', { count: online.data.players.length })}
                                    {data.slots ? ` / ${data.slots}` : ''}
                                </button>
                            ) : online.data || online.error ? (
                                t('overview.unanswered')
                            ) : (
                                t('overview.asking')
                            )}
                        </Fact>
                        <Fact name={t('overview.mods')}>
                            <button type='button' className='arktl-link arktl-number' onClick={() => go('mods')}>
                                {data.mods ? t('overview.mod_count', { count: data.mods }) : t('overview.no_mods')}
                            </button>
                        </Fact>
                        <Fact name={t('overview.cluster')}>
                            <button type='button' className='arktl-link' onClick={() => go('cluster')}>
                                {data.cluster ? <bdi>{data.cluster}</bdi> : t('overview.no_cluster')}
                            </button>
                        </Fact>
                        {data.event?.due && data.event.status === 'waiting' && (
                            <Fact name={t('overview.event')}>
                                <button type='button' className='arktl-link' onClick={() => go('rates')}>
                                    {t('overview.event_until', { when: exactly(data.event.due, locale) })}
                                </button>
                            </Fact>
                        )}
                    </dl>
                    <div className='arktl-acts'>
                        {restarts && console && power && (
                            <Button disabled={!running || !!data.job} onClick={() => setAsking(true)}>
                                {t('overview.restart')}
                            </Button>
                        )}
                        {restarts && console && (
                            <Button isSecondary color='grey' className='arktl-text' disabled={!running || quick.isPending} onClick={() => quick.mutate({ path: '/saves/now', say: t('overview.saved') })}>
                                {t('overview.save')}
                            </Button>
                        )}
                    </div>
                    {restarts && console && running && (
                        <div role='group' aria-label={t('overview.time')} className='arktl-quick'>
                            <span className='arktl-quiet'>{t('overview.time')}</span>
                            {times.map(([time, name]) => (
                                <button key={time} type='button' disabled={quick.isPending} onClick={() => quick.mutate({ path: '/time', body: { time }, say: t('overview.time_done') })}>
                                    {t(`overview.${name}`)}
                                </button>
                            ))}
                        </div>
                    )}
                </Card>
            </div>
            <div className='arktl-stack'>
                <Card>
                    <h3 className='arktl-title'>{data.warnings.length ? t('overview.look') : t('overview.fine')}</h3>
                    {data.warnings.length === 0 && <p className='arktl-quiet'>{t('overview.fine_about')}</p>}
                    <ul className='arktl-rows'>
                        {data.warnings.map((one) => (
                            <li key={one.code} className='arktl-row'>
                                <div className='arktl-row-text'>
                                    <span className='arktl-row-name'>
                                        <Dot tone='warn' />
                                        {t(`warn.${one.code}`)}
                                    </span>
                                    <span className='arktl-quiet'>{t(`warn.${one.code}_about`, { name: one.code === 'event_stuck' ? t(`stops.${one.name}`) : (one.name ?? '') })}</span>
                                </div>
                                {fix[one.code] && (
                                    <Button isSecondary color='grey' className='arktl-text' onClick={() => go(fix[one.code]!)}>
                                        {t('overview.show')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </Card>
                {data.history.length > 0 && (
                    <Card>
                        <h3 className='arktl-title'>{t('overview.history')}</h3>
                        <ul className='arktl-rows'>
                            {data.history.map((job) => (
                                <li key={job.id} className='arktl-row'>
                                    <div className='arktl-row-text'>
                                        <span className='arktl-row-name'>
                                            <Dot tone={job.status === 'done' ? 'good' : job.status === 'failed' ? 'bad' : 'off'} />
                                            {t(`job.kind.${job.kind}`)}
                                        </span>
                                        <span className='arktl-quiet'>
                                            {job.status === 'failed' ? t(`stops.${job.note ?? 'trouble'}`) : t(`job.status.${job.status}`)}
                                        </span>
                                    </div>
                                    <span className='arktl-quiet'>{when(job.at, locale)}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
                <Wrong error={error} />
            </div>
            <Apply open={asking} title={t('overview.restart')} go={t('overview.restart')} running pending={restart.isPending} error={restart.error} onClose={() => setAsking(false)} onGo={(how) => restart.mutate(how)} />
        </div>
    );
}
