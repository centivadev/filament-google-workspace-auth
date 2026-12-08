<?php

use CentivaDev\FilamentGoogleWorkspaceAuth\Filament\Pages\GoogleLogin;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('renders the sign-in button in a full-width actions container', function () {
    $this->get(Filament::getPanel('admin')->getLoginUrl())
        ->assertOk()
        ->assertSee('fi-ac fi-width-full', escape: false)
        ->assertSee(route('filament-google-workspace-auth.redirect'), escape: false);
});

it('refuses temporary file uploads from guests', function () {
    Livewire::test(GoogleLogin::class)
        ->call('_startUpload', 'avatar', [['name' => 'shell.php', 'size' => 128, 'type' => 'image/png']], false)
        ->assertForbidden();
});
