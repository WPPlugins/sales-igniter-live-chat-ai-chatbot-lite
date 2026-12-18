// A modal dialog on the native <dialog> element: focus trap, Escape and the backdrop come with it.
import { useEffect, useRef, useState } from '@wordpress/element';
import { _x } from '@wordpress/i18n';
import { Icon } from '../icons';

let uid = 0;

export function Dialog({ title, onClose, children, footer, width = 520 }) {
  const ref = useRef(null);
  // one id per dialog: a dialog can open over another (the password check over a form)
  const [titleId] = useState(() => `silc-dialog-title-${++uid}`);
  useEffect(() => {
    const el = ref.current;
    if (el && !el.open) {
      el.showModal();
    }
    return () => el && el.open && el.close();
  }, []);
  return (
    <dialog
      ref={ref}
      className="silc-dialog"
      style={{ width }}
      aria-labelledby={titleId}
      onClose={onClose}
      onClick={(e) => {
        if (e.target === ref.current) {
          onClose();
        }
      }}
    >
      <div className="silc-dialog__head">
        <h2 id={titleId}>{title}</h2>
        <button type="button" className="silc-ibtn" aria-label={_x('Close', 'verb', 'sales-igniter-live-chat-ai-chatbot-lite')} onClick={onClose}>
          <Icon name="x" size={16} />
        </button>
      </div>
      <div className="silc-dialog__body">{children}</div>
      {footer ? <div className="silc-dialog__foot">{footer}</div> : null}
    </dialog>
  );
}
