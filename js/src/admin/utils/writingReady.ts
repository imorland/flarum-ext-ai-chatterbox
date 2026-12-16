import app from 'flarum/admin/app';
import { aiPayload, CONNECTIONS_SETTING, DEFAULT_SETTING, FEATURES_SETTING, parseObject } from 'ext:flarum/ai/admin/utils/settings';
import type { Connection, FeatureSettings } from 'ext:flarum/ai/admin/utils/settings';

const WRITING = 'ianm-ai-chatterbox.writing';

/**
 * The same test as flarum/ai's `available()`, from the settings the admin panel
 * holds, so it's right as soon as they come back from saving them.
 */
export default function writingReady(): boolean {
  // After updating from a version that didn't need it, it may not be enabled yet, and has no helpers to call.
  if (!app.initializers.has('flarum-ai')) return false;

  const { settings } = app.data;
  const feature = parseObject<FeatureSettings>(settings[FEATURES_SETTING])[WRITING];

  if (!feature?.enabled) return false;

  const { lockedConnections, lockedDefault } = aiPayload();
  const connections = { ...parseObject<Connection>(settings[CONNECTIONS_SETTING]), ...lockedConnections };

  return [feature.connection, lockedDefault ?? settings[DEFAULT_SETTING]].some((name) => !!name && name in connections);
}
