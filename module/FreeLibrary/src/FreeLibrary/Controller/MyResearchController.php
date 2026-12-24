<?php

namespace FreeLibrary\Controller;

use Laminas\Validator\EmailAddress;
use VuFind\Auth\UserSessionPersistenceInterface;
use VuFind\Exception\ILS as ILSException;

class MyResearchController extends \VuFind\Controller\MyResearchController
{
    /**
     * Handle direct email updates (when verify_email is disabled in config.ini)
     */
    public function changeEmailAction()
    {
        $verifyEnabled = !empty($this->getConfigArray()['Authentication']['verify_email']);

        if (!$verifyEnabled && $this->formWasSubmitted()) {
            if (!($user = $this->getUser())) {
                return $this->forceLogin();
            }

            $newEmail = trim((string)$this->params()->fromPost('email', ''));
            if ((new EmailAddress())->isValid($newEmail)) {
                // Update Symphony first; abort before parent saves to VuFind if SYMWS fails
                if (!$this->pushEmailToSymphony($user, $newEmail)) {
                    return $this->redirect()->toRoute('myresearch-changeemail');
                }
            }
        }

        return parent::changeEmailAction();
    }

    /**
     * Handle verified email updates (when verify_email is enabled in config.ini)
     */
    public function verifyEmailAction()
    {
        $authData = $this->getDbService(UserSessionPersistenceInterface::class)->getEmailVerificationData();

        if ($authData && $this->formWasSubmitted()) {
            $user = $this->getUser();
            $code = trim((string)$this->getRequest()->getPost()->get('verification_code', ''));
            $pendingEmail = $user ? trim((string)$user->getPendingEmail()) : '';

            // Validate code and expiration before syncing to Symphony
            $isNotExpired = !isset($authData['expires']) || time() <= (int)$authData['expires'];
            $isCodeValid = $isNotExpired && !empty($code) && !empty($authData['hash'])
                && hash_equals((string)$authData['hash'], hash('sha256', $code));

            if ($user && !empty($pendingEmail) && $isCodeValid) {
                // Update Symphony first; abort before parent saves to VuFind if SYMWS fails
                if (!$this->pushEmailToSymphony($user, $pendingEmail)) {
                    return $this->createViewModel(compact('authData'));
                }
            }
        }

        return parent::verifyEmailAction();
    }

    /**
     * Push the validated email address to Symphony via SYMWS 6.4.3
     *
     * @param \VuFind\Db\Entity\UserEntityInterface $user  Active VuFind user
     * @param string                                $email Validated email address
     *
     * @return bool
     */
    protected function pushEmailToSymphony($user, string $email): bool
    {
        $patron = $this->catalogLogin();
        if (!is_array($patron) && $user->getCatUsername()) {
            $patron = ['cat_username' => $user->getCatUsername()];
        }

        if (empty($patron['cat_username'])) {
            $this->flashMessenger()->addErrorMessage('Unable to locate your library barcode. Email not updated.');
            return false;
        }

        try {
            $this->getILS()->updatePatronEmail($patron, $email);
            return true;
        } catch (ILSException $e) {
            $this->logError('Symphony email sync failed: ' . $e->getMessage());
            $this->flashMessenger()->addErrorMessage(
                'We could not update your email address in the library system right now. Your existing email was kept.'
            );
            return false;
        }
    }
}