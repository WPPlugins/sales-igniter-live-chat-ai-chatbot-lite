// `window.silcKit`: what an extension's own bundle shares with this app, so it gets the one copy of everything that keeps
// state, and of the components that belong to it. The build of such a bundle turns an import of one of `modules` into a
// read from here (tools/build.mjs); the list there must name the same modules.
import * as api from './api';
import * as realtime from './realtime';
import * as notify from './notify';
import * as router from './router';
import * as registry from './registry';
import * as icons from './icons';
import * as Dialog from './components/Dialog';
import * as DocsLink from './components/DocsLink';
import * as Field from './components/Field';
import * as Palette from './components/Palette';
import * as format from './inbox/format';
import * as followups from './inbox/followups';
import * as views from './inbox/views';
import * as Bulk from './inbox/Bulk';
import * as Composer from './inbox/Composer';
import * as ConversationPane from './inbox/ConversationPane';
import * as ListPane from './inbox/ListPane';
import * as ProfilePane from './inbox/ProfilePane';
import * as peopleFormat from './people/format';
import * as Ai from './screens/Ai';
import * as Inbox from './screens/Inbox';
import * as Placeholder from './screens/Placeholder';
import * as Profile from './screens/Profile';
import * as Routing from './screens/Routing';
import * as SavedReplies from './screens/SavedReplies';
import * as SettingsScreen from './screens/SettingsScreen';
import * as Widget from './screens/Widget';

window.silcKit = {
  api: api.api,
  boot: api.boot,
  can: api.can,
  realtime,
  notify,
  router,
  registry,
  modules: {
    api,
    realtime,
    notify,
    router,
    registry,
    icons,
    'components/Dialog': Dialog,
    'components/DocsLink': DocsLink,
    'components/Field': Field,
    'components/Palette': Palette,
    'inbox/format': format,
    'inbox/followups': followups,
    'inbox/views': views,
    'inbox/Bulk': Bulk,
    'inbox/Composer': Composer,
    'inbox/ConversationPane': ConversationPane,
    'inbox/ListPane': ListPane,
    'inbox/ProfilePane': ProfilePane,
    'people/format': peopleFormat,
    'screens/Ai': Ai,
    'screens/Inbox': Inbox,
    'screens/Placeholder': Placeholder,
    'screens/Profile': Profile,
    'screens/Routing': Routing,
    'screens/SavedReplies': SavedReplies,
    'screens/SettingsScreen': SettingsScreen,
    'screens/Widget': Widget,
  },
};
