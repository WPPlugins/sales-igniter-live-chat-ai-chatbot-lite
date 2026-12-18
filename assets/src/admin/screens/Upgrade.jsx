// Upgrade: what the separate paid plugins add. Everything on this page ships in the plugin: the logo, the icons, the
// styles and the font. It loads nothing from outside; the links and the form only leave the site when the owner uses
// them. No prices here: they change, and a price in a plugin goes stale on every site that installed it. The buttons
// open the checkout, which shows the live price for 1 site or 10.
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { boot } from '../api';
import { Icon } from '../icons';

const SHOP = 'https://rentalbookingsoftware.com';
const SOURCE = 'utm_source=sales-igniter-live-chat-ai-chatbot-lite';
const checkout = (option) =>
  `${SHOP}/checkout/?edd_action=add_to_cart&download_id=40701&edd_options[price_id]=${option}&${SOURCE}`;
const ACCOUNT = `${SHOP}/my-account/`;
const DOCS = `https://salesigniterchat.com/docs/?${SOURCE}`;
const SIGNUP = `${SHOP}/wp-json/si-lite/v1/subscribe`;
const PRIVACY = `${SHOP}/privacy-policy/`;

const PLANS = [
  {
    id: 'lite',
    name: 'Lite',
    line: __('Free, from WordPress.org', 'sales-igniter-live-chat-ai-chatbot-lite'),
    sites: __('Stays free with no time limit.', 'sales-igniter-live-chat-ai-chatbot-lite'),
  },
  {
    id: 'regular',
    name: 'Regular',
    tag: 'Live Chat',
    line: __('A separate paid plugin with a year of support and updates. The checkout shows the current price.', 'sales-igniter-live-chat-ai-chatbot-lite'),
    sites: __('For 1 site, or 10 sites.', 'sales-igniter-live-chat-ai-chatbot-lite'),
    buy: __('Buy Regular', 'sales-igniter-live-chat-ai-chatbot-lite'),
    one: 1,
    ten: 2,
    primary: true,
  },
  {
    id: 'helpdesk',
    name: 'Help Desk',
    tag: 'Live Chat + Help Desk',
    line: __('A separate paid plugin with a year of support and updates. The checkout shows the current price.', 'sales-igniter-live-chat-ai-chatbot-lite'),
    sites: __('For 1 site, or 10 sites.', 'sales-igniter-live-chat-ai-chatbot-lite'),
    buy: __('Buy Help Desk', 'sales-igniter-live-chat-ai-chatbot-lite'),
    one: 3,
    ten: 4,
  },
];

// [feature, benefit line, Lite, Regular, Help Desk]
const ROWS = [
  [__('Widget', 'sales-igniter-live-chat-ai-chatbot-lite'), [
    [__('Chat widget, questions before the chat, ratings', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Your colours and your words.', 'sales-igniter-live-chat-ai-chatbot-lite'), 1, 1, 1],
    [__('Proactive messages', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Say hello first, by page, time or scroll.', 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1],
  ]],
  [__('Inbox', 'sales-igniter-live-chat-ai-chatbot-lite'), [
    [__('Full-screen team inbox', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Assign, notes, snooze, saved replies.', 'sales-igniter-live-chat-ai-chatbot-lite'), 1, 1, 1],
    [__('Purchases beside the chat', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Orders, licences, subscriptions, rentals.', 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1],
  ]],
  [__('AI', 'sales-igniter-live-chat-ai-chatbot-lite'), [
    [__('AI chatbot on your own key', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Answers from your pages, with sources, and hands over to a person.', 'sales-igniter-live-chat-ai-chatbot-lite'), 1, 1, 1],
    [__('AI that learns more', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Other websites, PDFs and files, written answers.', 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1],
    [__('AI for your team', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Suggest a reply, Summarise, hand-over notes.', 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1],
    [__('Store-aware AI', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Live prices, order and rental lookups.', 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1],
  ]],
  [__('Team', 'sales-igniter-live-chat-ai-chatbot-lite'), [
    [__('Unlimited team members and office hours', 'sales-igniter-live-chat-ai-chatbot-lite'), __('No seat fees.', 'sales-igniter-live-chat-ai-chatbot-lite'), 1, 1, 1],
    [__('Phone notifications', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Push alerts and an app on your phone.', 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1],
    [__('Routing rules and groups', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Send chats by page, country or language.', 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1],
    [__('Instant delivery and typing preview', 'sales-igniter-live-chat-ai-chatbot-lite'), '', 0, 1, 1],
  ]],
  [__('Email', 'sales-igniter-live-chat-ai-chatbot-lite'), [
    [__('Email alerts to your team', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Waiting chats and messages left.', 'sales-igniter-live-chat-ai-chatbot-lite'), 1, 1, 1],
    [
      __('Seamless chat to email, and email to chat', 'sales-igniter-live-chat-ai-chatbot-lite'),
      __('When a customer goes offline, the chat carries on by email, and their email replies come back into the same chat.', 'sales-igniter-live-chat-ai-chatbot-lite'),
      0,
      1,
      1,
    ],
  ]],
  [__('Visitors', 'sales-igniter-live-chat-ai-chatbot-lite'), [
    [__('Live visitors on a world map', 'sales-igniter-live-chat-ai-chatbot-lite'), __("Who is on the site, the page they're on, where they are.", 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1],
    [__('Visitor journey', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Pages seen this visit and earlier visits.', 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1],
  ]],
  [__('Websites', 'sales-igniter-live-chat-ai-chatbot-lite'), [[__('Several websites in one inbox', 'sales-igniter-live-chat-ai-chatbot-lite'), __('One team, one inbox, many sites.', 'sales-igniter-live-chat-ai-chatbot-lite'), 0, 1, 1]]],
  ['Help Desk', [
    [__('Tickets, teams, SLA timers and macros', 'sales-igniter-live-chat-ai-chatbot-lite'), '', 0, 0, 1],
    [__('Ticket form and My support tickets', 'sales-igniter-live-chat-ai-chatbot-lite'), '', 0, 0, 1],
    [__('Secure details for client logins', 'sales-igniter-live-chat-ai-chatbot-lite'), '', 0, 0, 1],
    [__('AI drafts and reports', 'sales-igniter-live-chat-ai-chatbot-lite'), '', 0, 0, 1],
  ]],
  [__('Support', 'sales-igniter-live-chat-ai-chatbot-lite'), [
    [__('Updates and support', 'sales-igniter-live-chat-ai-chatbot-lite'), __('Lite: WordPress.org updates and the forum. Paid: a year of support and updates.', 'sales-igniter-live-chat-ai-chatbot-lite'), 1, 1, 1],
  ]],
];

function Mark({ on, plan }) {
  return (
    <td className="silc-up__mark" data-plan={plan}>
      {on ? (
        <span className="silc-up__yes" role="img" aria-label={__('Included', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          <Icon name="check" size={14} strokeWidth={2.4} />
        </span>
      ) : (
        <span className="silc-up__no" role="img" aria-label={__('Not included', 'sales-igniter-live-chat-ai-chatbot-lite')}>
          —
        </span>
      )}
    </td>
  );
}

function Plan({ plan }) {
  return (
    <section className="silc-card silc-up__plan" aria-labelledby={`silc-up-${plan.id}`}>
      <h2 className="silc-card__title" id={`silc-up-${plan.id}`}>
        {plan.name}
        {plan.tag ? <span className="silc-up__tag">{plan.tag}</span> : null}
      </h2>
      <p className="silc-up__price">
        {plan.price ? <strong>{plan.price}</strong> : null} {plan.line}
      </p>
      <p className="silc-up__sites">{plan.sites}</p>
      <div className="silc-up__action">
        {plan.buy ? (
          <>
            <a
              className={`silc-btn ${plan.primary ? 'silc-btn--primary' : 'silc-btn--secondary'}`}
              href={checkout(plan.one)}
              target="_blank"
              rel="noopener noreferrer"
            >
              {plan.buy}
            </a>
            <a className="silc-up__ten" href={checkout(plan.ten)} target="_blank" rel="noopener noreferrer">
              {__('Buy for 10 sites', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </a>
          </>
        ) : (
          <span className="silc-up__installed">
            <Icon name="check" size={16} strokeWidth={2.4} /> {__('Installed', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </span>
        )}
      </div>
    </section>
  );
}

export function UpgradeScreen() {
  return (
    <div className="silc-page silc-up">
      <header className="silc-up__head">
        <img src={`${boot.assetsUrl}img/sales-igniter-logo.png`} alt="Sales Igniter" width="102" height="44" />
        <div>
          <h1 className="silc-up__title">
            Live Chat Lite <span className="silc-up__version">{boot.version}</span>
          </h1>
          <p className="silc-up__line">
            {__('Lite stays free with no time limit. Regular and Help Desk are separate plugins that add the features below.', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </p>
        </div>
      </header>

      <div className="silc-up__plans">
        {PLANS.map((plan) => (
          <Plan key={plan.id} plan={plan} />
        ))}
      </div>
      <p className="silc-up__note">
        {__('Licensed per site, not per seat: every team member is included, and 1 site comes with a second activation for its staging copy. Already on Live Chat? You can move up to Help Desk from your account. Also included in the Ultimate package for WooCommerce.', 'sales-igniter-live-chat-ai-chatbot-lite')}
      </p>

      <h2 className="silc-up__h2">{__('Compare', 'sales-igniter-live-chat-ai-chatbot-lite')}</h2>
      <table className="silc-up__table">
        <thead>
          <tr>
            <th scope="col">{__('Feature', 'sales-igniter-live-chat-ai-chatbot-lite')}</th>
            <th scope="col">Lite</th>
            <th scope="col">Regular</th>
            <th scope="col">Help Desk</th>
          </tr>
        </thead>
        {ROWS.map(([group, rows]) => (
          <tbody key={group}>
            <tr className="silc-up__group">
              <th scope="colgroup" colSpan="4">
                {group}
              </th>
            </tr>
            {rows.map(([feature, line, lite, regular, helpdesk]) => (
              <tr key={feature}>
                <th scope="row">
                  {feature}
                  {line ? <span className="silc-up__benefit">{line}</span> : null}
                </th>
                <Mark on={lite} plan="Lite" />
                <Mark on={regular} plan="Regular" />
                <Mark on={helpdesk} plan="Help Desk" />
              </tr>
            ))}
          </tbody>
        ))}
      </table>

      <div className="silc-up__after">
        <section className="silc-card silc-up__box" aria-labelledby="silc-up-bought">
          <h2 className="silc-card__title" id="silc-up-bought">
            {__('Already bought? Install Regular.', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </h2>
          <ol className="silc-up__steps">
            <li>
              {createInterpolateElement(
                __('Download "Sales Igniter Live Chat & AI Chatbot" from <a>your account at rentalbookingsoftware.com/my-account/</a> (the link is also in your purchase email).', 'sales-igniter-live-chat-ai-chatbot-lite'),
                { a: <a href={ACCOUNT} target="_blank" rel="noopener noreferrer" /> }
              )}
            </li>
            <li>
              {__('In WordPress, go to Plugins > Add New Plugin > Upload Plugin, choose the zip, then Install and Activate. Regular installs as its own plugin, next to Lite.', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </li>
            <li>{__('Paste your licence key under Live Chat > Licence.', 'sales-igniter-live-chat-ai-chatbot-lite')}</li>
            <li>
              {__("Your chats, contacts and settings stay. Regular includes Lite's code. If your Lite copy is older, Regular switches it off and you can delete it.", 'sales-igniter-live-chat-ai-chatbot-lite')}
            </li>
          </ol>
          <p className="silc-up__docs">
            <a href={DOCS} target="_blank" rel="noopener noreferrer">
              {__('Read the docs', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </a>
          </p>
        </section>

        <section className="silc-card silc-up__box" aria-labelledby="silc-up-news">
          <h2 className="silc-card__title" id="silc-up-news">
            {__('Sales Igniter news', 'sales-igniter-live-chat-ai-chatbot-lite')}
          </h2>
          <p className="silc-help">{__("How-to guides and news from Sales Igniter. Leave this empty if you'd rather not.", 'sales-igniter-live-chat-ai-chatbot-lite')}</p>
          <form className="silc-up__form" method="post" action={SIGNUP} target="_blank" rel="noopener noreferrer">
            <label className="silc-up__label" htmlFor="silc-up-email">
              {__('Email address', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </label>
            <div className="silc-up__row">
              <input id="silc-up-email" type="email" name="email" required autoComplete="email" defaultValue="" />
              <input type="hidden" name="source" value="live-chat-lite" />
              <button type="submit" className="silc-btn silc-btn--secondary">
                {__('Join the list', 'sales-igniter-live-chat-ai-chatbot-lite')}
              </button>
            </div>
          </form>
          <p className="silc-up__small">
            {__('When you press the button, the email address you enter (with a plugin source tag) is sent to Sales Igniter (rentalbookingsoftware.com), which manages the list with Brevo. Every email has an unsubscribe link.', 'sales-igniter-live-chat-ai-chatbot-lite')}{' '}
            <a href={PRIVACY} target="_blank" rel="noopener noreferrer">
              {__('Privacy policy', 'sales-igniter-live-chat-ai-chatbot-lite')}
            </a>
          </p>
        </section>
      </div>
    </div>
  );
}
