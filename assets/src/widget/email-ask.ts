// When the chat shows the email card (views.tsx). Nobody can answer live: either nobody is online and the AI is off
// (`offline`), or the visitor asked for a person and nobody could take the chat (`replyLater`, from the server). With an
// address on file the card only says where the reply goes; without one it asks, unless the site asks for no email.

export type EmailCard = 'ask' | 'saved' | null;

export function emailCard(o: { hasConversation: boolean; offline: boolean; replyLater: boolean; askEmail: boolean; email: string | null }): EmailCard {
  if (!o.hasConversation || !(o.offline || o.replyLater)) {
    return null;
  }
  if (o.email) {
    return 'saved';
  }
  return o.askEmail ? 'ask' : null;
}

/** The card's words: the site's away text while nobody is online and the AI is off, otherwise the "reply later" ask. */
export function emailCardText(offline: boolean): 'away' | 'later' {
  return offline ? 'away' : 'later';
}
