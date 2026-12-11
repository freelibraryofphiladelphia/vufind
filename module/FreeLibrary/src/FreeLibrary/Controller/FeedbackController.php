<?php

/**
 * FreeLibrary feedback controller.
 *
 * PHP version 8
 *
 * @category VuFind
 * @package  Controller
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org Main Site
 */

namespace FreeLibrary\Controller;

/**
 * Extends the core feedback controller to send the main feedback page to the
 * library's external contact URL when one is configured.
 *
 * @category VuFind
 * @package  Controller
 * @author   Matthew Murphy <murphym@freelibrary.org>
 * @license  http://opensource.org/licenses/gpl-2.0.php GNU General Public License
 * @link     https://vufind.org/wiki/development:plugins:controllers Wiki
 */
class FeedbackController extends \VuFind\Controller\FeedbackController
{
    /**
     * Display Feedback home form, redirecting to the external contact page
     * when a contact_url is configured.
     *
     * @return mixed
     */
    public function homeAction()
    {
        $url = $this->getContactUrl();
        if (!empty($url)) {
            return $this->redirect()->toUrl($url);
        }
        return parent::homeAction();
    }

    /**
     * Resolve the external contact URL from the module's FreeLibrary.ini.
     *
     * @return string
     */
    protected function getContactUrl(): string
    {
        $config = $this->getConfigArray('FreeLibrary');
        return (string)($config['Feedback']['contact_url'] ?? '');
    }
}
