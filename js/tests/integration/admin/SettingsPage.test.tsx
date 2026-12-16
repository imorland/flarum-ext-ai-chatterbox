import { jest } from '@jest/globals';
import bootstrapAdmin from '@flarum/jest-config/src/bootstrap/admin';
import app from 'flarum/admin/app';
import ExtensionPage from 'flarum/admin/components/ExtensionPage';
import mq from 'mithril-query';
import flatten from 'flat';
import jsYaml from 'js-yaml';
import fs from 'fs';
import { extend } from '../../../src/admin';

const ID = 'ianm-ai-chatterbox';

const extension = (id: string) => ({
  id,
  version: '1.0.0',
  description: '',
  icon: { name: 'fas fa-cog' },
  links: {},
  extra: { 'flarum-extension': { title: id } },
});

const tabOfSetting: Record<string, string> = {
  enabled: 'general',
  user_count: 'general',
  enabled_tags: 'general',
  prompt: 'general',
  frequency: 'activity',
  active_start: 'activity',
  active_end: 'activity',
  enable_discussions: 'activity',
  weight_discussions: 'activity',
  enable_replies: 'activity',
  weight_replies: 'activity',
  enable_likes: 'activity',
  weight_likes: 'activity',
  simulate_typing: 'activity',
  delay_min: 'activity',
  delay_max: 'activity',
  feed_urls: 'topics',
  news_share: 'topics',
  conversation_continue_chance: 'conversation',
  conversation_max_depth: 'conversation',
  max_replies_per_thread: 'conversation',
  busy_thread_gate: 'conversation',
};

const aiData = { lockedConnections: {}, lockedDefault: null as string | null };
const translations = flatten(jsYaml.load(fs.readFileSync(new URL('../../../../locale/en.yml', import.meta.url), 'utf8')) as object) as Record<
  string,
  string
>;

beforeAll(() => {
  bootstrapAdmin({
    extensions: { [ID]: extension(ID), 'flarum-ai': extension('flarum-ai') },
    settings: { extensions_enabled: JSON.stringify([ID, 'flarum-ai']) },
    dbDriver: 'sqlite',
  });

  (app.data as any)['flarum-ai'] = aiData;
  app.initializers.add('flarum-ai', () => {});
  app.translator.addTranslations(translations);
  extend.forEach((extender) => extender.extend(app, { name: ID, exports: {} }));
  app.boot();
});

const settings = () => (app.registry.getSettings(ID) ?? []).filter((s) => typeof s !== 'function') as any[];

test('every setting is in a section of its tab', () => {
  expect(Object.fromEntries(settings().map((s) => [s.setting.replace(`${ID}.`, ''), app.registry.getSettingLocation(ID, s).tab?.id]))).toEqual(
    tabOfSetting
  );
  settings().forEach((s) => expect(app.registry.getSettingLocation(ID, s).section).toBeDefined());
});

test('every label and help text is translated', () => {
  const used = fs.readFileSync(new URL('../../../src/admin/extend.tsx', import.meta.url), 'utf8').match(/ianm-ai-chatterbox\.admin\.[\w.]+/g) ?? [];

  expect(used.length).toBeGreaterThan(40);
  expect(used.filter((key) => !(key in translations))).toEqual([]);
});

describe('the notice that nothing can be written', () => {
  const connections = JSON.stringify({ main: { driver: 'anthropic' } });
  const on = (extra = {}) => JSON.stringify({ 'ianm-ai-chatterbox.writing': { enabled: true, ...extra } });

  const shown = (stored: Record<string, string>, data = {}) => {
    ['connections', 'default_connection', 'features'].forEach((key) => delete app.data.settings[`flarum-ai.${key}`]);
    Object.entries(stored).forEach(([key, value]) => (app.data.settings[`flarum-ai.${key}`] = value));
    Object.assign(aiData, { lockedConnections: {}, lockedDefault: null }, data);

    return mq(ExtensionPage, { id: ID, tab: 'general' }).has('.Alert--warning');
  };

  test('is there until the feature is on and has a connection', () => {
    expect(shown({})).toBe(true);
    expect(shown({ connections, default_connection: 'main' })).toBe(true);
    expect(shown({ features: on() })).toBe(true);
    expect(shown({ features: on({ connection: 'gone' }), connections })).toBe(true);
  });

  test('is there while flarum/ai is not enabled', () => {
    const has = jest.spyOn(app.initializers, 'has').mockReturnValue(false);

    expect(shown({ features: on(), connections, default_connection: 'main' })).toBe(true);
    has.mockRestore();
  });

  test('goes once it can write', () => {
    expect(shown({ features: on(), connections, default_connection: 'main' })).toBe(false);
    expect(shown({ features: on({ connection: 'main' }), connections })).toBe(false);
    expect(shown({ features: on() }, { lockedConnections: { fixed: { driver: 'openai' } }, lockedDefault: 'fixed' })).toBe(false);
  });
});
