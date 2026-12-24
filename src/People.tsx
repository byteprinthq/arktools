import { Alert, Button, Card, Input, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { useAgain, useApi, useRead, type Entry, type Online, type People as Data, type Restart } from './api';
import { Apply } from './Restart';
import { Field, Pending, Sure, toWrong } from './ui';
import { when, useWords } from './words';

const valid = (id: string, edition: 'se' | 'sa') => (edition === 'sa' ? /^[0-9a-f]{32}$/i : /^(\d{17}|\d{19})$/).test(id);

function Names({ list, title, about, entries, edition, may, act }: { list: 'admins' | 'whitelist'; title: string; about: string; entries: Entry[]; edition: 'se' | 'sa'; may: boolean; act: (body: unknown) => Promise<unknown> }) {
    const { t, problem } = useWords();
    const [id, setId] = useState('');
    const [name, setName] = useState('');
    const [wrong, setWrong] = useState<string | null>(null);
    const [gone, setGone] = useState<Entry | null>(null);
    const send = useMutation({
        mutationFn: (body: { do: string; id: string; name?: string }) => act({ list, ...body }),
        onSuccess: (_, body) => {
            if (body.do === 'add') {
                setId('');
                setName('');
            }
            setGone(null);
        },
        onError: (error) => setWrong(problem(error)),
    });

    return (
        <Card>
            <h3 className='arktl-title'>{title}</h3>
            <p className='arktl-quiet'>{about}</p>
            {entries.length === 0 && <p className='arktl-none'>{t(`people.none_${list}`)}</p>}
            <ul className='arktl-rows arktl-long'>
                {entries.map((one) => (
                    <li key={one.id} className='arktl-row'>
                        <div className='arktl-row-text'>
                            <span className='arktl-row-name'>
                                <bdi>{one.name || one.id}</bdi>
                            </span>
                            {one.name && <bdi className='arktl-quiet arktl-number'>{one.id}</bdi>}
                        </div>
                        {may && (
                            <Button isSecondary color='grey' className='arktl-text' onClick={() => setGone(one)}>
                                {t('people.remove')}
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            {may && (
                <form
                    className='arktl-add'
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!valid(id.trim(), edition)) {
                            setWrong(t(`people.bad_${edition}`));
                            return toWrong();
                        }
                        setWrong(null);
                        send.mutate({ do: 'add', id: id.trim(), name });
                    }}
                >
                    <Field label={t('people.id')} help={t(`people.id_help_${edition}`)} wrong={wrong}>
                        {(field, described) => <Input id={field} aria-describedby={described} value={id} dir='ltr' maxLength={32} onChange={(event) => { setId(event.target.value); setWrong(null); }} />}
                    </Field>
                    <Field label={t('people.name')}>{(field) => <Input id={field} value={name} maxLength={60} onChange={(event) => setName(event.target.value)} />}</Field>
                    <Button type='submit' isSecondary color='grey' className='arktl-text' isLoading={send.isPending && send.variables?.do === 'add'}>
                        {t('people.add')}
                    </Button>
                </form>
            )}
            <Sure open={gone !== null} title={t('people.remove')} go={t('people.remove')} pending={send.isPending} error={send.error} onClose={() => setGone(null)} onGo={() => send.mutate({ do: 'remove', id: gone!.id })}>
                {t(`people.remove_${list}`, { name: gone?.name || gone?.id || '' })}
            </Sure>
        </Card>
    );
}

export function People() {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const again = useAgain();
    const console = useServerPermission('control.console');
    const admins = useServerPermission('ext.arktools.admins');
    const creates = useServerPermission('file.create');
    const writes = useServerPermission('file.update') && creates;
    const { data, error, refetch } = useRead<Data>('/people', 'people');
    const running = data?.state === 'running';
    const online = useRead<Online>('/people/online', 'online', () => 30_000);
    const [asking, setAsking] = useState<{ do: 'kick' | 'ban' | 'unban'; who: Entry } | null>(null);
    const [turning, setTurning] = useState<boolean | null>(null);
    const person = useMutation({
        mutationFn: (what: { do: string; id: string; name: string }) => api.post('/people', what),
        onSuccess: () => {
            toast.success(t('people.sent'));
            setAsking(null);
            again();
        },
    });
    const turn = useMutation({
        mutationFn: (restart: Restart | null) => api.post('/whitelist', { on: turning, restart }),
        onSuccess: () => {
            setTurning(null);
            again();
        },
    });
    const list = async (body: unknown) => {
        await api.post('/list', body);
        again();
    };

    if (!data) return <Pending error={error} again={refetch} />;

    return (
        <div className='arktl-two'>
            <div className='arktl-stack'>
                <Card>
                    <div className='arktl-head'>
                        <h3>{t('people.online')}</h3>
                        {running && console && (
                            <Button isSecondary color='grey' className='arktl-text' isLoading={online.isFetching} onClick={() => online.refetch()}>
                                {t('people.refresh')}
                            </Button>
                        )}
                    </div>
                    {!running ? (
                        <p className='arktl-none'>{t('people.off')}</p>
                    ) : !console ? (
                        <p className='arktl-none'>{t('overview.no_right')}</p>
                    ) : online.error ? (
                        <p className='arktl-wrong'>{problem(online.error)}</p>
                    ) : !online.data ? (
                        <p className='arktl-none'>{t('overview.asking')}</p>
                    ) : online.data.players === null ? (
                        <>
                            <p className='arktl-none'>{t('people.unread')}</p>
                            {online.data.said.length > 0 && (
                                <pre className='arktl-code' dir='ltr'>
                                    {online.data.said.join('\n')}
                                </pre>
                            )}
                        </>
                    ) : online.data.players.length === 0 ? (
                        <p className='arktl-none'>{t('people.nobody')}</p>
                    ) : (
                        <ul className='arktl-rows arktl-long'>
                            {online.data.players.map((one) => (
                                <li key={one.id} className='arktl-row'>
                                    <div className='arktl-row-text'>
                                        <bdi className='arktl-row-name'>{one.name}</bdi>
                                        <bdi className='arktl-quiet arktl-number'>{one.id}</bdi>
                                    </div>
                                    <span className='arktl-row-acts'>
                                        <Button isSecondary color='grey' className='arktl-text' onClick={() => setAsking({ do: 'kick', who: one })}>
                                            {t('people.kick')}
                                        </Button>
                                        <Button isSecondary color='grey' className='arktl-text' onClick={() => setAsking({ do: 'ban', who: one })}>
                                            {t('people.ban')}
                                        </Button>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
                <Card>
                    <h3 className='arktl-title'>{t('people.bans')}</h3>
                    <p className='arktl-quiet'>{t('people.bans_about')}</p>
                    {data.bans.length === 0 && <p className='arktl-none'>{t('people.none_bans')}</p>}
                    <ul className='arktl-rows arktl-long'>
                        {data.bans.map((one) => (
                            <li key={one.id} className='arktl-row'>
                                <div className='arktl-row-text'>
                                    <bdi className='arktl-row-name'>{one.name || one.id}</bdi>
                                    <span className='arktl-quiet'>{when(one.at, locale)}</span>
                                </div>
                                {console && (
                                    <Button isSecondary color='grey' className='arktl-text' disabled={!running} onClick={() => setAsking({ do: 'unban', who: one })}>
                                        {t('people.unban')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
            <div className='arktl-stack'>
                <Card>
                    <div className='arktl-switch'>
                        <Switch checked={data.whitelist_on} disabled={!data.whitelist_may} onChange={(on) => { turn.reset(); setTurning(on); }} label={t('people.only')} description={data.whitelist_may ? t('people.only_about') : t('stops.no_args')} controlPosition='end' />
                    </div>
                </Card>
                {data.too_big && <Alert type='warning'>{t('people.too_big')}</Alert>}
                <Names list='whitelist' title={t('people.whitelist')} about={t('people.whitelist_about')} entries={data.whitelist} edition={data.edition} may={writes} act={list} />
                {data.admins && <Names list='admins' title={t('people.admins')} about={t('people.admins_about')} entries={data.admins} edition={data.edition} may={admins && writes} act={list} />}
            </div>
            <Sure
                open={asking !== null}
                title={t(`people.${asking?.do ?? 'kick'}`)}
                go={t(`people.${asking?.do ?? 'kick'}`)}
                pending={person.isPending}
                error={person.error}
                onClose={() => setAsking(null)}
                onGo={() => person.mutate({ do: asking!.do, id: asking!.who.id, name: asking!.who.name })}
            >
                {t(`people.${asking?.do ?? 'kick'}_ask`, { name: asking?.who.name || asking?.who.id || '' })}
            </Sure>
            <Apply open={turning !== null} title={t('people.only')} go={t(turning ? 'people.turn_on' : 'people.turn_off')} running={data.state !== 'offline'} later pending={turn.isPending} error={turn.error} onClose={() => setTurning(null)} onGo={(restart) => turn.mutate(restart)}>
                <p>{t(turning ? 'people.on_ask' : 'people.off_ask', { count: data.whitelist.length })}</p>
            </Apply>
        </div>
    );
}
