import { Alert, Button, Card, Input, Select, Switch } from '@pterodactyl/sdk';
import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { useAgain, useApi, useRead, type ClusterData, type Member, type Restart } from './api';
import { Apply } from './Restart';
import { Dot, Field, Pending, Sure, toWrong, Wrong } from './ui';
import { number, useWords } from './words';

const rules = ['survivors', 'creatures', 'items'] as const;

export function Cluster() {
    const { t, locale } = useWords();
    const api = useApi();
    const again = useAgain();
    const { data, error, refetch } = useRead<ClusterData>('/cluster', 'cluster', (found) => (found?.cluster?.members.some((one) => one.job) ? 3000 : false));
    const [id, setId] = useState('');
    const [tried, setTried] = useState(false);
    const [other, setOther] = useState('');
    const [out, setOut] = useState<Member | null>(null);
    const [asking, setAsking] = useState(false);
    const [done, setDone] = useState<{ name: string | null; why: string | null }[] | null>(null);
    const create = useMutation({ mutationFn: () => api.post('/cluster', { id: id.trim() || null }), onSuccess: again });
    const add = useMutation({
        mutationFn: () => api.post('/cluster/members', { server: other }),
        onSuccess: () => {
            setOther('');
            again();
        },
    });
    const remove = useMutation({
        mutationFn: () => api.del(`/cluster/members/${out!.uuid}`),
        onSuccess: () => {
            setOut(null);
            again();
        },
    });
    const change = useMutation({ mutationFn: (body: { rules: Record<string, boolean>; folder: string | null }) => api.put('/cluster', body), onSuccess: again });
    const apply = useMutation({
        mutationFn: (restart: Restart | null) => api.post<{ done: { name: string | null; why: string | null }[] }>('/cluster/apply', { restart }),
        onSuccess: (answer) => {
            setAsking(false);
            setDone(answer.done);
            again();
        },
    });

    if (!data) return <Pending error={error} again={refetch} />;
    const cluster = data.cluster;
    const bad = id.trim() !== '' && !/^[A-Za-z0-9_-]{4,40}$/.test(id.trim());

    if (!cluster) {
        return (
            <Card>
                <div className='arktl-stack'>
                    <h3 className='arktl-title'>{t('cluster.none')}</h3>
                    <p>{t('cluster.what')}</p>
                    <ol className='arktl-how'>
                        <li>{t('cluster.step1')}</li>
                        <li>{t('cluster.step2')}</li>
                        <li>{t('cluster.step3')}</li>
                    </ol>
                    {data.may && (
                        <form
                            className='arktl-add'
                            onSubmit={(event) => {
                                event.preventDefault();
                                setTried(true);
                                if (bad) return toWrong();
                                create.mutate();
                            }}
                        >
                            <Field label={t('cluster.id')} help={t('cluster.id_help')} wrong={tried && bad ? t('stops.cluster_id') : null}>
                                {(field, described) => <Input id={field} aria-describedby={described} value={id} dir='ltr' maxLength={40} onChange={(event) => setId(event.target.value)} />}
                            </Field>
                            <Button type='submit' isLoading={create.isPending}>
                                {t('cluster.create')}
                            </Button>
                        </form>
                    )}
                    <Wrong error={create.error} />
                </div>
            </Card>
        );
    }

    const wrong = cluster.members.flatMap((one) => one.checks);
    const full = data.limit > 0 && cluster.members.length >= data.limit;
    const set = (key: string, value: boolean) => change.mutate({ rules: { ...cluster.rules, [key]: value }, folder: cluster.folder });

    return (
        <div className='arktl-two'>
            <div className='arktl-stack'>
                <Card>
                    <div className='arktl-head'>
                        <h3>
                            <bdi>{cluster.id}</bdi>
                        </h3>
                        <span className='arktl-quiet arktl-number'>{data.limit > 0 ? t('mods.of', { count: cluster.members.length, most: number(data.limit, locale) }) : t('cluster.servers', { count: cluster.members.length })}</span>
                    </div>
                    <p className='arktl-quiet'>{wrong.length > 0 ? t('cluster.not_ready') : cluster.members.every((one) => one.checked) ? t('cluster.ready') : t('cluster.ready_part')}</p>
                    <ul className='arktl-rows'>
                        {cluster.members.map((one, n) => (
                            <li key={one.uuid ?? n} className='arktl-row'>
                                <div className='arktl-row-text'>
                                    <span className='arktl-row-name'>
                                        <Dot tone={one.job ? 'busy' : one.checks.length ? 'warn' : one.checked ? 'good' : 'off'} />
                                        <bdi>{one.name ?? t('cluster.hidden')}</bdi>
                                        {one.self && <span className='arktl-quiet'>{t('cluster.this')}</span>}
                                    </span>
                                    {one.job ? (
                                        <span className='arktl-quiet'>{t(`job.step.${one.job.step}`)}</span>
                                    ) : (
                                        one.checks.map((check) => (
                                            <span key={check} className='arktl-quiet'>
                                                {t(`cluster.check.${check}`)}
                                            </span>
                                        ))
                                    )}
                                    {!one.job && !one.checked && <span className='arktl-quiet'>{t('cluster.unchecked')}</span>}
                                </div>
                                {data.may && one.uuid && (
                                    <Button isSecondary color='grey' className='arktl-text' onClick={() => { remove.reset(); setOut(one); }}>
                                        {t('cluster.remove')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                    {data.may && (
                        <div className='arktl-add'>
                            <Field label={t('cluster.add')} help={data.others.length === 0 ? t('cluster.no_others') : full ? t('stops.limit_cluster', { count: data.limit }) : t('cluster.add_help')}>
                                {(field) => <Select id={field} disabled={full || data.others.length === 0} value={other || null} placeholder={t('cluster.choose')} onChange={(value) => setOther(String(value))} options={data.others.map((one) => ({ value: one.uuid, label: one.name }))} />}
                            </Field>
                            <Button isSecondary color='grey' className='arktl-text' disabled={!other || full} isLoading={add.isPending} onClick={() => add.mutate()}>
                                {t('cluster.put')}
                            </Button>
                        </div>
                    )}
                    <Wrong error={add.error} />
                </Card>
                {done && (
                    <Card>
                        <ul className='arktl-rows'>
                            {done.map((one, n) => (
                                <li key={n} className='arktl-row'>
                                    <span className='arktl-row-name'>
                                        <Dot tone={one.why ? 'bad' : 'good'} />
                                        <bdi>{one.name ?? t('cluster.hidden')}</bdi>
                                    </span>
                                    <span className='arktl-quiet'>{one.why ? t(`stops.${one.why}`) : t('cluster.applied')}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
            </div>
            <div className='arktl-stack'>
                <Card>
                    <div className='arktl-stack'>
                        <h3 className='arktl-title'>{t('cluster.folder')}</h3>
                        {data.folders.length === 0 && !cluster.folder ? (
                            <Alert type='warning'>{t('cluster.admin')}</Alert>
                        ) : (
                            <Field label={t('cluster.folder_pick')} help={t('cluster.folder_help')}>
                                {(field) => <Select id={field} disabled={!data.may || change.isPending} value={cluster.folder} placeholder={t('cluster.choose')} onChange={(value) => change.mutate({ rules: cluster.rules, folder: String(value) })} options={[...new Set([...data.folders, ...(cluster.folder ? [cluster.folder] : [])])].map((one) => ({ value: one, label: one }))} />}
                            </Field>
                        )}
                        <h3 className='arktl-title'>{t('cluster.rules')}</h3>
                        {rules.map((what) => (
                            <div key={what} className='arktl-rule'>
                                <span className='arktl-label'>{t(`cluster.${what}`)}</span>
                                <Switch checked={cluster.rules[`take_${what}`] !== false} disabled={!data.may || change.isPending} onChange={(on) => set(`take_${what}`, on)} label={t('cluster.take')} controlPosition='end' />
                                <Switch checked={cluster.rules[`bring_${what}`] !== false} disabled={!data.may || change.isPending} onChange={(on) => set(`bring_${what}`, on)} label={t('cluster.bring')} controlPosition='end' />
                            </div>
                        ))}
                        <Wrong error={change.error} />
                        {data.may && (
                            <div className='arktl-acts'>
                                <Button onClick={() => { apply.reset(); setDone(null); setAsking(true); }}>{t('cluster.apply')}</Button>
                            </div>
                        )}
                        <p className='arktl-quiet'>{t('cluster.untested')}</p>
                    </div>
                </Card>
            </div>
            <Apply open={asking} title={t('cluster.apply')} go={t('cluster.apply')} running={true} pending={apply.isPending} error={apply.error} onClose={() => setAsking(false)} onGo={(restart) => apply.mutate(restart)}>
                <p>{t('cluster.apply_about', { count: cluster.members.length })}</p>
            </Apply>
            <Sure open={out !== null} title={t('cluster.remove')} go={t('cluster.remove')} pending={remove.isPending} error={remove.error} onClose={() => setOut(null)} onGo={() => remove.mutate()}>
                {t('cluster.remove_about', { name: out?.name ?? '' })}
            </Sure>
        </div>
    );
}
