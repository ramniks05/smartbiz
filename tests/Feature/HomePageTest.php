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
            ->assertSee(asset('images/home/hero.jpg'), escape: false);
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
            ->assertSee('id="contact"', escape: false)
            ->assertSee('info@digitalcreatorss.com');
    }

    public function test_announces_appointment_booking_as_coming_soon(): void
    {
        $this->get(route('home'))
            ->assertSeeInOrder(['id="appointments"', 'Coming soon', 'Appointment booking on WhatsApp'], escape: false);
    }
}
