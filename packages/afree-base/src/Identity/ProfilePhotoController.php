<?php
declare(strict_types=1);
namespace Afree\Base\Identity;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class ProfilePhotoController
{
    public function show(Request $request): Response
    {
        $photo = DB::table('base_profile_photos')->where('user_id', $request->user()->id)->first();
        abort_unless($photo, 404);
        return response(base64_decode($photo->encoded_image, true), 200, [
            'Content-Type' => $photo->media_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['photo' => ['required', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048', 'dimensions:max_width=4096,max_height=4096']], [
            'photo.mimetypes' => 'Choisissez une photo JPG, PNG ou WebP.',
            'photo.max' => 'La photo ne doit pas dépasser 2 Mo.',
            'photo.dimensions' => 'La photo ne doit pas dépasser 4 096 pixels par côté.',
        ]);
        $file = $request->file('photo');
        DB::table('base_profile_photos')->upsert([[
            'user_id' => $request->user()->id,
            'media_type' => $file->getMimeType(),
            'encoded_image' => base64_encode($file->get()),
        ]], ['user_id'], ['media_type','encoded_image']);
        return redirect()->route('afree.profile.settings')->with('module_status', 'Photo de profil enregistrée.');
    }

    public function remove(Request $request): RedirectResponse
    {
        DB::table('base_profile_photos')->where('user_id', $request->user()->id)->delete();
        return redirect()->route('afree.profile.settings')->with('module_status', 'Photo de profil retirée.');
    }
}