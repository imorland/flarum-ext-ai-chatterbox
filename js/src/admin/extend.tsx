import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import commonExtend from '../common/extend';
import AiNotice from './components/AiNotice';

export default [
  ...commonExtend,

  new Extend.Admin()
    .tab(() => ({ id: 'general', label: app.translator.trans('ianm-ai-chatterbox.admin.tabs.general'), icon: 'fas fa-cog' }))
    .tab(() => ({ id: 'activity', label: app.translator.trans('ianm-ai-chatterbox.admin.tabs.activity'), icon: 'fas fa-chart-line' }))
    .tab(() => ({ id: 'topics', label: app.translator.trans('ianm-ai-chatterbox.admin.tabs.topics'), icon: 'fas fa-newspaper' }))
    .tab(() => ({ id: 'conversation', label: app.translator.trans('ianm-ai-chatterbox.admin.tabs.conversation'), icon: 'fas fa-comments' }))

    .section(() => ({ id: 'status', tab: 'general', label: app.translator.trans('ianm-ai-chatterbox.admin.sections.status') }))
    .section(() => ({
      id: 'members',
      tab: 'general',
      label: app.translator.trans('ianm-ai-chatterbox.admin.sections.members'),
      description: app.translator.trans('ianm-ai-chatterbox.admin.sections.members_description'),
    }))
    .customSetting(() => <AiNotice />, 0, 'status')
    .setting(() => ({
      section: 'status',
      setting: 'ianm-ai-chatterbox.enabled',
      type: 'boolean',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.enabled_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.enabled_help'),
    }))
    .setting(() => ({
      section: 'members',
      setting: 'ianm-ai-chatterbox.user_count',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.user_count_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.user_count_help'),
      min: 0,
    }))
    .setting(() => ({
      section: 'members',
      setting: 'ianm-ai-chatterbox.enabled_tags',
      type: 'flarum-tags.select-tags',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.enabled_tags_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.enabled_tags_help'),
    }))
    .setting(() => ({
      section: 'members',
      setting: 'ianm-ai-chatterbox.prompt',
      type: 'textarea',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.prompt_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.prompt_help'),
    }))

    .section(() => ({ id: 'pace', tab: 'activity', label: app.translator.trans('ianm-ai-chatterbox.admin.sections.pace') }))
    .section(() => ({
      id: 'active-hours',
      tab: 'activity',
      label: app.translator.trans('ianm-ai-chatterbox.admin.sections.active_hours'),
      description: app.translator.trans('ianm-ai-chatterbox.admin.sections.active_hours_description'),
    }))
    .section(() => ({
      id: 'types',
      tab: 'activity',
      label: app.translator.trans('ianm-ai-chatterbox.admin.sections.types'),
      description: app.translator.trans('ianm-ai-chatterbox.admin.sections.types_description'),
    }))
    .section(() => ({
      id: 'realism',
      tab: 'activity',
      label: app.translator.trans('ianm-ai-chatterbox.admin.sections.realism'),
      description: app.translator.trans('ianm-ai-chatterbox.admin.sections.realism_description'),
    }))
    .setting(() => ({
      section: 'pace',
      setting: 'ianm-ai-chatterbox.frequency',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.frequency_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.frequency_help'),
      min: 0,
    }))
    .setting(() => ({
      section: 'active-hours',
      setting: 'ianm-ai-chatterbox.active_start',
      type: 'time',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.active_start_label'),
    }))
    .setting(() => ({
      section: 'active-hours',
      setting: 'ianm-ai-chatterbox.active_end',
      type: 'time',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.active_end_label'),
    }))
    .setting(() => ({
      section: 'types',
      setting: 'ianm-ai-chatterbox.enable_discussions',
      type: 'boolean',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.enable_discussions_label'),
    }))
    .setting(() => ({
      section: 'types',
      setting: 'ianm-ai-chatterbox.weight_discussions',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.weight_discussions_label'),
      min: 0,
    }))
    .setting(() => ({
      section: 'types',
      setting: 'ianm-ai-chatterbox.enable_replies',
      type: 'boolean',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.enable_replies_label'),
    }))
    .setting(() => ({
      section: 'types',
      setting: 'ianm-ai-chatterbox.weight_replies',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.weight_replies_label'),
      min: 0,
    }))
    .setting(() => ({
      section: 'types',
      setting: 'ianm-ai-chatterbox.enable_likes',
      type: 'boolean',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.enable_likes_label'),
    }))
    .setting(() => ({
      section: 'types',
      setting: 'ianm-ai-chatterbox.weight_likes',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.weight_likes_label'),
      min: 0,
    }))
    .setting(() => ({
      section: 'realism',
      setting: 'ianm-ai-chatterbox.simulate_typing',
      type: 'boolean',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.simulate_typing_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.simulate_typing_help'),
    }))
    .setting(() => ({
      section: 'realism',
      setting: 'ianm-ai-chatterbox.delay_min',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.delay_min_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.delay_help'),
      min: 0,
    }))
    .setting(() => ({
      section: 'realism',
      setting: 'ianm-ai-chatterbox.delay_max',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.delay_max_label'),
      min: 0,
    }))

    .section(() => ({
      id: 'news',
      tab: 'topics',
      label: app.translator.trans('ianm-ai-chatterbox.admin.sections.news'),
      description: app.translator.trans('ianm-ai-chatterbox.admin.sections.news_description'),
    }))
    .setting(() => ({
      section: 'news',
      setting: 'ianm-ai-chatterbox.feed_urls',
      type: 'textarea',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.feed_urls_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.feed_urls_help'),
    }))
    .setting(() => ({
      section: 'news',
      setting: 'ianm-ai-chatterbox.news_share',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.news_share_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.news_share_help'),
      min: 0,
      max: 1,
      step: 0.05,
    }))

    .section(() => ({
      id: 'threads',
      tab: 'conversation',
      label: app.translator.trans('ianm-ai-chatterbox.admin.sections.threads'),
      description: app.translator.trans('ianm-ai-chatterbox.admin.sections.threads_description'),
    }))
    .setting(() => ({
      section: 'threads',
      setting: 'ianm-ai-chatterbox.conversation_continue_chance',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.conversation_continue_chance_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.conversation_continue_chance_help'),
      min: 0,
      max: 1,
      step: 0.05,
    }))
    .setting(() => ({
      section: 'threads',
      setting: 'ianm-ai-chatterbox.conversation_max_depth',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.conversation_max_depth_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.conversation_max_depth_help'),
      min: 1,
    }))
    .setting(() => ({
      section: 'threads',
      setting: 'ianm-ai-chatterbox.max_replies_per_thread',
      type: 'number',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.max_replies_per_thread_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.max_replies_per_thread_help'),
      min: 1,
    }))
    .setting(() => ({
      section: 'threads',
      setting: 'ianm-ai-chatterbox.busy_thread_gate',
      type: 'boolean',
      label: app.translator.trans('ianm-ai-chatterbox.admin.settings.busy_thread_gate_label'),
      help: app.translator.trans('ianm-ai-chatterbox.admin.settings.busy_thread_gate_help'),
    })),
];
