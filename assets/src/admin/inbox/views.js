// The inbox's views, in the order they show. An extension adds its own with add('inbox.view', { id, order, label }).
import { __, _x } from '@wordpress/i18n';
import { add, list } from '../registry';

add('inbox.view', { id: 'all', order: 10, label: __('All open', 'sales-igniter-live-chat-ai-chatbot-lite') });
add('inbox.view', { id: 'mine', order: 20, label: _x('Mine', 'inbox view: conversations assigned to me', 'sales-igniter-live-chat-ai-chatbot-lite') });
add('inbox.view', { id: 'ai', order: 30, label: _x('AI', 'inbox view: conversations the AI handles', 'sales-igniter-live-chat-ai-chatbot-lite') });
add('inbox.view', { id: 'waiting', order: 40, label: _x('Waiting', 'inbox view: conversations waiting for a person', 'sales-igniter-live-chat-ai-chatbot-lite') });
add('inbox.view', { id: 'snoozed', order: 60, label: _x('Snoozed', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite') });
add('inbox.view', { id: 'resolved', order: 70, label: _x('Resolved', 'conversation status', 'sales-igniter-live-chat-ai-chatbot-lite') });

/** [[id, label], …] */
export function inboxViews() {
  return list('inbox.view').map((v) => [v.id, v.label]);
}
