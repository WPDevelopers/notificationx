import { __ } from '@wordpress/i18n'
import React, { useState } from 'react'
import ReactModal from 'react-modal'
import nxHelper, { assetsURL } from '../../core/functions'
import NxIcon from '../../components/NxIcon'

const PRICING_URL = 'https://notificationx.com/#pricing'

const FEATURES = [
  { icon: 'map-pin', label: __('Location-specific notifications', 'notificationx') },
  { icon: 'layout', label: __('Custom popup notifications', 'notificationx') },
  { icon: 'ticket', label: __('Promotional offers with coupons', 'notificationx') },
  { icon: 'package', label: __('Sales counts & low-stock alerts', 'notificationx') },
  { icon: 'bell', label: __('Attention-grabbing flashing tabs', 'notificationx') },
]

// One-time upsell shown on the Dashboard to free users. Every way out
// (close, "Maybe later", Esc, a click outside) dismisses it for good.
const InitialPopup = ({ onDismiss }) => {
  const [isOpen, setIsOpen] = useState(true)
  const banner = assetsURL('image/reports/popup-banner.png', false)

  const handleDismiss = () => {
    // Close at once; a failed request must not trap the user in the modal.
    setIsOpen(false)
    nxHelper.post('miscellaneous', { action: 'dismiss_initial_popup' }).catch(() => {})
  }

  return (
    <ReactModal
      isOpen={isOpen}
      onRequestClose={handleDismiss}
      onAfterClose={() => onDismiss && onDismiss()}
      className="nx-upgrade-modal"
      overlayClassName="nx-upgrade-overlay"
      closeTimeoutMS={150}
      ariaHideApp={false}
      aria={{ labelledby: 'nx-upgrade-modal-title', describedby: 'nx-upgrade-modal-desc' }}
    >
      <button
        type="button"
        className="nx-upgrade-modal__close"
        onClick={handleDismiss}
        aria-label={__('Close', 'notificationx')}
      >
        <NxIcon name="close" size={18} />
      </button>

      <div className="nx-upgrade-modal__body">
        <span className="nx-upgrade-modal__badge">
          <NxIcon name="crown" size={13} strokeWidth={2} />
          {__('NotificationX PRO', 'notificationx')}
        </span>

        <h2 id="nx-upgrade-modal-title" className="nx-upgrade-modal__title">
          {__('Turn more visitors into customers', 'notificationx')}
        </h2>
        <p id="nx-upgrade-modal-desc" className="nx-upgrade-modal__desc">
          {__('Upgrade to PRO and unlock advanced alerts built to drive clicks and sales.', 'notificationx')}
        </p>

        <ul className="nx-upgrade-modal__features">
          {FEATURES.map(({ icon, label }) => (
            <li key={icon} className="nx-upgrade-modal__feature">
              <span className="nx-upgrade-modal__feature-icon" aria-hidden="true">
                <NxIcon name={icon} size={15} />
              </span>
              {label}
            </li>
          ))}
        </ul>

        <div className="nx-upgrade-modal__actions">
          <a
            className="nx-upgrade-modal__cta"
            href={PRICING_URL}
            target="_blank"
            rel="noopener noreferrer"
          >
            <NxIcon name="crown" size={16} strokeWidth={2} />
            {__('Unlock All Features', 'notificationx')}
          </a>
          <button type="button" className="nx-upgrade-modal__later" onClick={handleDismiss}>
            {__('Maybe later', 'notificationx')}
          </button>
        </div>

        <p className="nx-upgrade-modal__guarantee">
          <NxIcon name="shield-check" size={14} />
          {__('14-day money-back guarantee. No risk.', 'notificationx')}
        </p>
      </div>

      <div className="nx-upgrade-modal__media" aria-hidden="true">
        <img src={banner} alt="" width="289" height="223" />
      </div>
    </ReactModal>
  )
}

export default InitialPopup
