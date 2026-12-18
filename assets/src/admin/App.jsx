import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { can } from './api';
import * as rt from './realtime';
import * as notify from './notify';
import { Rail } from './Rail';
import { Slot, add, applyFilters, list } from './registry';
import { useRoute } from './router';
import { SettingsScreen } from './screens/SettingsScreen';
import { Placeholder } from './screens/Placeholder';
import { InboxScreen } from './screens/Inbox';
import { SavedRepliesScreen } from './screens/SavedReplies';
import { ContactsScreen } from './screens/Contacts';
import { NotificationsScreen } from './screens/Notifications';
import { RoutingScreen } from './screens/Routing';
import { WidgetScreen } from './screens/Widget';
import { UpgradeScreen } from './screens/Upgrade';
import { Palette } from './components/Palette';

const answers = () => can('silc_answer_chats');
const manages = () => can('silc_manage_settings');

/**
 * The app's sections: the rail shows them in `order`. `title` and `icon` for the rail and the page title, `component`
 * gets { route, navigate }, `allowed()` says who may open it, `rail()` who sees it on the rail (false: nobody).
 */
add('screen', { id: 'inbox', order: 10, title: __('Inbox', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'inbox', allowed: answers, component: InboxScreen });
add('screen', { id: 'contacts', order: 30, title: __('Contacts', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'users', allowed: answers, component: ContactsScreen });
add('screen', {
  id: 'ai',
  order: 40,
  title: __('AI Chatbot', 'sales-igniter-live-chat-ai-chatbot-lite'),
  icon: 'spark',
  rail: manages,
  allowed: manages,
  component: ({ route, navigate }) => <SettingsScreen title={__('AI Chatbot', 'sales-igniter-live-chat-ai-chatbot-lite')} route={route} navigate={navigate} base="ai" />,
});
add('screen', { id: 'replies', order: 50, title: __('Saved replies', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'zap', allowed: answers, component: SavedRepliesScreen });
add('screen', { id: 'routing', order: 80, title: __('Routing and hours', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'route', rail: manages, allowed: manages, component: RoutingScreen });
add('screen', { id: 'widget', order: 90, title: __('Widget', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'widget', rail: manages, allowed: manages, component: WidgetScreen });
add('screen', {
  id: 'settings',
  order: 100,
  title: __('Settings', 'sales-igniter-live-chat-ai-chatbot-lite'),
  icon: 'sliders',
  rail: manages,
  allowed: manages,
  component: ({ route, navigate }) => <SettingsScreen title={__('Settings', 'sales-igniter-live-chat-ai-chatbot-lite')} route={route} navigate={navigate} base="settings" />,
});
add('screen', { id: 'notifications', order: 110, title: __('Notifications', 'sales-igniter-live-chat-ai-chatbot-lite'), rail: () => false, allowed: answers, component: NotificationsScreen });
add('screen', { id: 'upgrade', order: 120, title: __('Upgrade', 'sales-igniter-live-chat-ai-chatbot-lite'), icon: 'upgrade', rail: manages, allowed: manages, component: UpgradeScreen });

export function App() {
  // `app.home`: where the app opens with no address of its own
  const [route, navigate] = useRoute(applyFilters('app.home', 'inbox'));
  const screens = list('screen');
  const screen = screens.find((s) => s.id === route[0]) || screens.find((s) => s.id === 'inbox');
  const section = screen.id;
  const [counts, setCounts] = useState(rt.counts() || {});
  const [presence, setPresence] = useState(rt.presence());

  useEffect(() => {
    rt.start();
    notify.start();
    list('startup').forEach((item) => item.run());
    return rt.subscribe((type, data) => {
      if (type === 'counts') {
        setCounts(data);
      } else if (type === 'presence') {
        setPresence(data);
      }
    });
  }, []);

  const unread = counts.unread || 0;
  useEffect(() => {
    document.title = (unread ? `(${unread}) ` : '') + sprintf(/* translators: %s: the name of a screen, e.g. Inbox */ __('%s · Live chat', 'sales-igniter-live-chat-ai-chatbot-lite'), screen.title);
  }, [section, unread]);

  return (
    <div className="silc-shell">
      <Rail
        active={section}
        navigate={navigate}
        badges={{ inbox: unread }}
        presence={presence}
        onPresence={(online) => rt.beat(online).catch(() => undefined)}
      />
      <main className="silc-main" id="silc-main">
        <Screen screen={screen} route={route} navigate={navigate} />
      </main>
      <Palette />
      <Slot name="app.end" />
    </div>
  );
}

function Screen({ screen, route, navigate }) {
  // `app.gate`: something to show instead of this section
  const gate = applyFilters('app.gate', null, screen.id);
  if (gate) {
    return gate;
  }
  const Section = screen.component;
  return screen.allowed() ? <Section route={route} navigate={navigate} /> : <NoAccess />;
}

function NoAccess() {
  return <Placeholder icon="lock" title={__('Administrators only', 'sales-igniter-live-chat-ai-chatbot-lite')} line={__('Ask an administrator to change these settings.', 'sales-igniter-live-chat-ai-chatbot-lite')} />;
}
