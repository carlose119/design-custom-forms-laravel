<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\Login;
use Filament\Schemas\Components\Utilities\Get;

class CustomLogin extends Login
{
    public function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema
            ->components([
                $this->getEmailFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getRememberFormComponent(),
                $this->getSocialLoginButtonsComponent(),
            ]);
    }

    protected function getSocialLoginButtonsComponent(): \Filament\Schemas\Components\Component
    {
        return \Filament\Schemas\Components\View::make('filament.auth.social-login-buttons');
    }
}
