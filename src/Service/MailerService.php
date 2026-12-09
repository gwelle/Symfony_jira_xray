<?php

namespace App\Service;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class MailerService{

    private string $activationAccountUrl;

    /**
     * MailerService constructor.
     * @param MailerInterface $mailer The mailer service for sending emails.
     * @param string $activationAccountUrl The base URL for account activation links.
     */
    public function __construct(private MailerInterface $mailer, string $activationAccountUrl){
        $this->activationAccountUrl = rtrim($activationAccountUrl, '/'); // pour éviter les doubles slashes
    }

    /**
     * Sends a confirmation email to the user with an activation link.
     * @param string $email The recipient's email address.
     * @param string $token The activation token to be included in the email.
     * @param string $userName The name of the user to personalize the email.
     * @param bool $isResend Indicates if this is a resend of the confirmation email.
     * @return void
     */
    public function sendConfirmationEmail(string $email, string $token, string $userName,bool $isResend = false) : void
    {
        // Construction de l'URL de confirmation avec le token d'activation
        $confirmationUrl = $this->activationAccountUrl . "/activate_account/".urlencode($token);

        if ($isResend) {
        $subject = 'Renvoi du lien de confirmation de votre compte';
        $html = "<p>Bonjour {$userName},</p>
                 <p>Voici un nouveau lien pour activer votre compte :</p>
                 <p><a href='{$confirmationUrl}'>Activer mon compte</a></p>";
        }
        else {
            $subject = 'Confirmation de votre compte';
            $html = "
                <p>Bonjour {$userName},</p>
                <p>Merci de vous être inscrit. Pour activer votre compte, cliquez sur ce lien :</p>
                <p><a href='{$confirmationUrl}'>Activer mon compte</a></p>
                <p>Ce lien est valable 24 heures.</p>";
            }

        $emailMessage = (new Email())
            ->from('no-reply@account.com')
            ->to($email)
            ->subject($subject)
            ->html($html);

        $this->mailer->send($emailMessage);
    }
}
