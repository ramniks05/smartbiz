<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomePageTest extends TestCase
{
    public function test_shows_the_dc_smartbiz_landing_page(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('DC SmartBiz AI')
            ->assertSee('Powered by Digital Creatorss')
            ->assertSee(asset('images/home/hero.jpg'), escape: false)
            ->assertSee('--navy: #0b1f3a', escape: false)
            ->assertSee('--gold: #c9a227', escape: false);
    }

    public function test_links_to_both_digital_creatorss_portals(): void
    {
        $this->get(route('home'))
            ->assertSee('href="https://digitalcreatorss.com"', escape: false)
            ->assertSee('href="https://whatsapp.digitalcreatorss.com"', escape: false);
    }

    public function test_offers_the_live_demo_and_contact_details(): void
    {
        $this->get(route('home'))
            ->assertSee('href="https://wa.me/918368142191?text=DC1001"', escape: false)
            ->assertDontSee('EXIT')
            ->assertSee('id="contact"', escape: false)
            ->assertSee('info@digitalcreatorss.com');
    }

    public function test_offers_appointment_booking_on_request(): void
    {
        $this->get(route('home'))
            ->assertSeeInOrder(['id="appointments"', 'Set up on request', 'Appointment booking on WhatsApp'], escape: false)
            ->assertDontSee('Coming soon');
    }
}
