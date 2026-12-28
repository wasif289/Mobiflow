<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Starting text for the public policy pages, plus the service delivery policy
 * Safepay's review asks for. Only empty pages are filled: text the super admin
 * has written in Settings -> Legal pages is never overwritten.
 */
return new class extends Migration {
    public function up(): void
    {
        foreach ($this->pages() as $slug => [$title, $body]) {
            DB::table('legal_pages')->insertOrIgnore(['slug' => $slug, 'title' => $title, 'body' => '', 'updated_at' => now()]);
            DB::table('legal_pages')->where('slug', $slug)->where('body', '')->update(['title' => $title, 'body' => trim($body), 'updated_at' => now()]);
        }
    }

    /** Nothing to undo: the text may have been edited since. */
    public function down(): void {}

    private function pages(): array
    {
        return [
            'terms' => ['Terms and Conditions', <<<'TXT'
# 1. Introduction

This website and the MobiFlow software are owned and operated by Faraz Ahmed, trading as Zifranic Solutions (referred to as "we", "us" and "our"). Our registered office and principal place of business are shown in the Business details at the top of this page and on our Contact page.

We offer this website and the MobiFlow service, including all information, tools and services available from it, to you, the user, conditioned upon your acceptance of all terms, conditions, policies and notices stated here.

If you have any problem placing your order on our website, or need support after placing an order, please call us on 0340 8042024 or email zifranicsolutions@gmail.com.

# 2. Applicability and updates

By visiting our site and/or purchasing something from us, you engage in our "Service" and agree to be bound by these terms and conditions, including the policies referenced here or available by hyperlink (Privacy Policy, Refund & Cancellation Policy, Service Delivery Policy). They apply to all users of the site, including browsers, customers, merchants and contributors of content.

You represent that you are of legal age to form a binding contract and are not a person barred from receiving services under the laws of Pakistan or other applicable jurisdiction.

We may update these terms from time to time. Each time you place an order on our website you agree to the latest version.

# 3. The service

MobiFlow is online software for mobile phone shops: stock by IMEI, sales and receipts, purchases, branch transfers, customer and supplier accounts, expenses and reports. It is a digital subscription. We do not sell mobile phones or any physical goods, so nothing is shipped.

New shops can try the service free for the period shown on our website; no card is needed. After that you choose a monthly or yearly plan. Prices, currencies and the limits of each plan are shown on our website and on the Billing page inside the app. Shops in Pakistan pay in Pakistani rupees; shops elsewhere pay in US dollars where offered. Online payments are made on the secure page of our payment provider, Safepay. We never see or store your card number or wallet PIN.

Subscriptions are not charged automatically. You pay each invoice yourself when you want to start or renew. If a subscription is not renewed, access to the app may be paused until you pay.

# 4. Terms of usage

You are prohibited from using this website or its content:

- for any unlawful purpose, or to ask others to take part in unlawful acts;
- to violate any international, federal, provincial or state law, regulation or rule;
- to record or trade stolen devices or to alter IMEI numbers;
- to infringe our intellectual property rights or those of others;
- to harass, abuse, insult, harm, defame, intimidate or discriminate against anyone;
- to submit false or misleading information;
- to upload or transmit viruses or malicious code, or to interfere with or get around the security of the service;
- to collect or track the personal information of others, or to spam, phish, crawl or scrape;
- for any obscene or immoral purpose.

We reserve the right to terminate your use of the service for violating any of these prohibited uses.

# 5. Intellectual property

This website and its related software and content (including images and designs) are the intellectual property of Zifranic Solutions and exclusively owned by us. The structure, organization and code of the software contain valuable trade secrets and confidential information of Zifranic Solutions. Except as expressly stated here, these terms do not grant you any intellectual property rights in the website and software, and all rights are reserved by Zifranic Solutions.

The records you enter into your shop belong to you. You allow us to store and process them only to provide the service.

# 6. Indemnity and limitation of liability

You agree to indemnify us and hold us harmless, together with our partners, officers, agents, contractors, service providers and employees, from any claim or demand, including reasonable legal fees, made by a third party because of your breach of these terms, or your violation of any law or the rights of a third party.

We do not guarantee that the service will never be interrupted or free of errors. To the extent permitted by law, we disclaim all warranties, express or implied, including merchantability and fitness for a particular purpose. Reports in the app are a business aid; you remain responsible for your accounts and taxes. Your use of the service is at your own risk. As far as the law allows, we are not liable for indirect losses such as lost profit, and our total liability is limited to the amount you paid us in the twelve months before the claim.

We reserve the right not to process an order, for example where a payment cannot be confirmed, the plan is no longer offered, or for any reason outside our control.

# 7. Termination

We may change or terminate your access to the service, with or without notice, if you have: (1) given us false or misleading registration information; (2) interfered with other users or the administration of our service; (3) been the subject of a request from law enforcement or other government authorities; or (4) otherwise violated these terms.

# 8. Severability and waiver

If any part of these terms is found to be unenforceable, it is amended to the minimum extent needed to make it enforceable, or if that is not possible it is removed and the rest stays in full force. If we do not enforce any of these terms, that is not a waiver. Any amendment or waiver must be made in writing and signed by us.

# 9. Complaints

For any complaint or query about this website or our service, call 0340 8042024 or email zifranicsolutions@gmail.com. We reply within 3 days of receiving it. See our Contact page and Refund & Cancellation Policy.

# 10. Governing law

Our Terms and Conditions are governed by the laws of the Islamic Republic of Pakistan and you agree that the courts of Hyderabad (including any consumer court) will have exclusive jurisdiction in any dispute that you have with us.
TXT],
            'privacy' => ['Privacy Policy', <<<'TXT'
# 1. Introduction

This Privacy Policy applies to the collection and processing of personal data ("Personal Data") by Zifranic Solutions ("we", "us") in connection with our website and the MobiFlow service. It explains how we collect and use your Personal Data and what we do with it.

By visiting our website and/or purchasing something from us, you agree to us handling your Personal Data in accordance with this Privacy Policy.

# 2. Personal data that we collect

Personal Data is any information about an individual from which that person can be identified. It does not include data where the identity has been removed (anonymous data).

Information you may provide through the website includes:

- Contact data: your name, email address, phone number and billing details.
- Profile data: the email and password you set for your account (the password is kept only in encrypted, one-way form), and the users you add to your shop.
- Communications that we exchange with you, including when you contact us with questions or feedback by email, phone or WhatsApp.
- Transactional data: your plan, invoices, order numbers, payment status and transaction reference, and the receipt you upload if you pay manually.
- Shop records you enter: products, IMEI numbers, sales, purchases and expenses, and the names and contact details of your customers and suppliers.

We also collect technical data such as sign-in cookies, IP address and error logs, used to keep the service secure and working.

# 3. How we use your Personal Data

- To provide the services you order from our website.
- To respond to your questions or requests.
- To send service messages such as invoices, payment confirmations and password resets.
- To improve our operations, content and website layout.
- To prevent, detect and manage risk against fraud and illegal activities.
- To comply with our financial, regulatory and other legal obligations.
- To resolve disputes that may arise.

We do not sell your information or use your shop records for advertising.

# 4. Who we share your Personal Data with

To provide our services, we may share your information with trusted third parties such as financial institutions and payment processors (for example Safepay), verification services, hosting and email providers, and any third party you have directly authorized to receive it. Card, wallet and bank details are entered on the payment provider's own secure page; we receive the result of the payment, not your card number or PIN. We also share information when the law requires it.

# 5. How we protect your Personal Data

We make reasonable efforts to keep security appropriate to the risk. Each shop's data is kept separate from other shops, access is protected by sign-in, and we use access controls, security protocols and technical and administrative measures designed to protect Personal Data against unauthorized access, destruction, loss, alteration or misuse. We have procedures to deal with any suspected data breach and will notify you and any regulator where we are legally required to do so.

# 6. How long we store your information

We keep your Personal Data only as long as necessary for the purposes we collected it for, including legal, regulatory, accounting and reporting requirements and the establishment or defence of legal claims. We keep it while your account is active or as needed to provide the service, to comply with our legal obligations or to verify your information with a financial institution.

# 7. Your choices

You can view and correct your records in the app and export them to Excel. To have your account and data deleted, or to ask what we hold about you, contact us using the details on our Contact page.

# 8. Changes

If this policy changes we will update the date on this page.
TXT],
            'refund' => ['Refund & Cancellation Policy', <<<'TXT'
MobiFlow is a subscription to online software, not a physical product. Please use the free trial to check that it suits your shop before you pay.

# Cancellation of orders

You can cancel an unpaid invoice at any time from the Billing page. You can cancel your subscription at any time: subscriptions are not charged automatically, so you simply do not pay the next invoice. Your plan stays active until the end of the period you have already paid for. If you paid and want to cancel before your plan is activated, contact us straight away and we will cancel the order and refund it in full.

# Returns, exchanges and refunds

There is nothing to return because the service is delivered online. You can ask for a full refund within 7 days of your first subscription payment if the service does not suit you, or if you are not satisfied with it.

A payment charged twice, or charged without your plan being activated and not fixed by us, is refunded in full.

Renewal payments and periods already used are otherwise not refundable, and we do not give partial refunds for unused days, unless the law requires it. You can switch to another plan when you next renew.

# How to ask for a refund

Email zifranicsolutions@gmail.com or call 0340 8042024 with your shop name, invoice number and payment reference. We reply within 3 days.

# Refund turnaround time

Once a refund is approved we process it within 3 working days. It is sent back to the original payment method (card, wallet or bank account) and normally reaches you within 7 to 14 working days in total, depending on your bank or wallet.

# Complaints

If you are not satisfied with the service or with how a request was handled, call 0340 8042024 or email zifranicsolutions@gmail.com. We reply within 3 days of receiving your complaint with a solution or, if we need more time to check, the date by which it will be resolved.
TXT],
            'delivery' => ['Service Delivery Policy', <<<'TXT'
MobiFlow is delivered online. No physical goods are shipped, so there is no courier, no shipping address and no delivery charge. The same applies to customers in Pakistan and in other countries, and no customs duties or import taxes are payable.

# When you get access

Your shop is created as soon as you sign up, and you can use it straight away during the free trial.

After a successful online payment your plan is activated automatically, usually within a few minutes. A manual bank or wallet payment is activated after we verify it, usually within a few hours.

# How you use it

Sign in from a web browser on a computer, tablet or phone with an internet connection. Your invoices are listed on the Billing page inside the app.

# Cancellation before activation

If you want to cancel after paying but before your plan is activated, contact us straight away; see our Refund & Cancellation Policy.

# If your plan did not activate

If you paid and your plan is not active after a few hours, do not pay again. Contact us on 0340 8042024 or zifranicsolutions@gmail.com with your invoice number and payment reference. We reply within 3 days.
TXT],
        ];
    }
};
