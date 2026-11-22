<?php

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

class A2BillingLocalMailer extends PHPMailer
{
    public function addrAppend($type, $addresses)
    {
        if ($type === 'To') {
            foreach ($addresses as $index => $address) {
                // Let the MTA qualify local mailboxes with its own host.
                $addresses[$index][0] = preg_replace('/@localhost\z/i', '', $address[0]);
            }
        }
        return parent::addrAppend($type, $addresses);
    }

    protected function sendmailSend($header, $body)
    {
        foreach (array('popen', 'pclose', 'escapeshellcmd', 'escapeshellarg') as $function) {
            if (!function_exists($function)) {
                throw new Exception('Local mail delivery requires the PHP function ' . $function);
            }
        }
        $command = escapeshellcmd($this->Sendmail);
        if ($this->Mailer === 'sendmail') {
            $command .= ' -oi -t';
        }
        // preSend has validated Sender. Quote the whole option as one argument.
        $pipe = popen($command . ' ' . escapeshellarg('-f' . $this->Sender), 'w');
        if (!$pipe) {
            throw new Exception('Cannot open ' . $this->Sendmail);
        }
        $message = $this->getSentMIMEMessage();
        $written = fwrite($pipe, $message);
        if (pclose($pipe) !== 0 || $written !== strlen($message)) {
            throw new Exception($this->Sendmail . ' failed to accept the message');
        }
        return true;
    }
}
