<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

class UserAvatarTest extends TestCase
{
    public function test_gravatar_can_be_disabled_for_the_client_area_and_admin_panel(): void
    {
        $user = new User(['email' => 'Someone@example.com']);
        $this->assertStringStartsWith('https://www.gravatar.com/avatar/' . md5('someone@example.com'), $user->avatar);

        config(['settings.gravatar_enabled' => false]);

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $user->avatar);
        $this->assertSame($user->avatar, $user->getFilamentAvatarUrl());
    }
}
