// Wording that an extension may replace with setLabels(). Screens read it when they draw, with label(key).
import { __, _x } from '@wordpress/i18n';
import { setLabels } from './registry';

setLabels({
  'ai.off': __('The AI Chatbot is switched off. Visitors are answered by people, or shown the message form.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'audit.help': __("Exports, deleted people and conversations, merges, blocks and rule changes, newest first. It names who did it, never the visitor's details.", 'sales-igniter-live-chat-ai-chatbot-lite'),
  'audit.kicker': __('Who did what: exports, deletions and rule changes.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'contact.eraseContents': __('their conversations and files and everything the team noted', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'contact.mergeNote': __("The other person's conversations and notes move here. This can't be undone.", 'sales-igniter-live-chat-ai-chatbot-lite'),
  'contact.newAddress': __('A new address is not verified until they confirm it.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'contacts.kicker': __('People who chatted or signed in.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'delete.contents': __('messages, files, notes and reminders', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'inbox.search': __('Search people and messages', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'notifications.kicker': __('How you hear about new chats in this browser.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'notifications.link': __('Notifications', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'notifications.team': __('Team settings (sounds and email alerts) are under', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'presence.here': __('Here now', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'presence.offline': __('No new chats; the AI or the message form covers.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'presence.seen': _x('Left', 'when a person was last on the site: Left 4m ago', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'routing.stepIn': __('The default rule doesn’t use the AI, so it won’t step in.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'setting.ai.budget_month_usd.help': __('When it is reached, new chats go to a person or the message form, and admins get an email.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'setting.ai.enabled.help': __('Needs a key for the answer model (Keys, below). Until then, chats go to people and the message form.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'setting.hours.closed.email': __('Closed: show the message form', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'setting.routing.ai_step_in_seconds.help': __('Someone is online but hasn’t answered yet: the AI helps in the meantime and says they can still join. Their first reply takes over. Also when a visitor asked for a person. Needs the AI Chatbot.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'setting.routing.default.email_only': __('Message form only', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'setting.routing.default.help': '',
  'setting.routing.default.person_then_ai': __('A person if one is online, else the AI, else the message form', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'setting.routing.default.person_then_email': __('A person if one is online, else the message form (no AI)', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'setting.routing.live_wait_minutes.help': __('After that, the visitor is asked to leave their email.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  'transfer.note': '',
  'widget.kicker': __('How the chat looks on your site.', 'sales-igniter-live-chat-ai-chatbot-lite'),
});
