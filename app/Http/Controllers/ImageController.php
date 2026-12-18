<?php

namespace App\Http\Controllers;

use App\Models\Gatekeeper;
use App\Models\Team;
use App\Models\User;
use App\Support\Images;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Intervention\Image\Exceptions\ImageException;

class ImageController extends Controller
{
    /** The kinds of photo kOS has. Each is also the name of its folder in storage/images. */
    private const PHOTO_TYPES = ['users', 'teams', 'gatekeepers'];

    /** The files an upload saves for one photo. */
    private const PHOTO_FILE_ENDINGS = ['.png', '.jpeg', '-512px.jpeg', '-256px.jpeg', '-128px.jpeg'];

    /** A photo's file name as kOS makes it: no folders, wildcards or file ending. */
    public const PHOTO_NAME_PATTERN = '/\A[A-Za-z0-9_-]+\z/';

    /* Displays image upload and crop interface */
    public function imageCrop($photo_type = null, $id = null): View
    {
        if (! in_array($photo_type, self::PHOTO_TYPES)) {
            $photo_type = null;
            $id = null;
        }

        return view('shared.imagecrop', compact('photo_type', 'id'));
    }

    /* returns the last image uploaded by user */

    public function getLastImage(): JsonResponse
    {
        return response()->json(['success' => 'done', 'filename' => session('last_image_upload')]);
    }

    /* Process cropped image for use by kOS */
    public function imageCropPost(Request $request): JsonResponse
    {
        // the kind of photo decides which folder it is saved in, so only accept the ones kOS has;
        // the folder is built only from the value that passed validation
        $validated = $request->validate([
            'photo_type' => ['required', 'string', Rule::in(self::PHOTO_TYPES)],
            'image' => ['required', 'string'],
        ]);
        $photo_type = $validated['photo_type'];

        // the bytes of the photo, refused unless they really are an image, before anything is saved
        $data = $this->image_bytes($validated['image']);

        // create random filename and set path
        $image_name = md5(Str::uuid().microtime());

        $rec = null;
        $path = public_path().'/storage/images/'.$photo_type.'/';

        if ($request->filled('id')) {
            // Update db records as needed
            switch ($photo_type) {
                case 'users':

                    // If image is uploaded as part of the application, don't update the record
                    if ($request->input('id') != 'new') {
                        // make sure user has permission to modify the user photo
                        if ((\Gate::allows('manage-users')) || ($request->input('id') == \Auth::user()->id)) {
                            $rec = User::find($request->input('id'));
                        }
                    }
                    break;
                case 'teams':
                    // make sure user has permission to modify the team photo
                    $team = Team::find($request->input('id'));
                    if ($team != null) {
                        if ((\Gate::allows('manage-teams')) || ($team->is_lead())) {
                            $rec = $team;
                        }
                    }
                    break;
                case 'gatekeepers':
                    // make sure user has permission to modify the gatekeeper photo
                    $gatekeeper = Gatekeeper::find($request->input('id'));
                    if ($gatekeeper != null) {
                        $team = Team::find($gatekeeper->team_id);
                        if ($team != null) {
                            $has_team = true;
                        } else {
                            $has_team = false;
                        }
                        if ((\Gate::allows('manage-gatekeepers')) || (($has_team) && ($team->is_lead()))) {
                            $rec = $gatekeeper;
                        }
                    }
                    break;
            }
        }

        $path_filename = $path.$image_name.'.png';

        // save file
        file_put_contents($path_filename, $data);

        // save jpg version of original and generate additional thumbnail sizes (reading turns the
        // photo the right way up)
        $img = Images::read($path_filename);
        $img->save($path.$image_name.'.jpeg', quality: Images::JPEG_QUALITY);
        $img->resize(512, 512);
        $img->save($path.$image_name.'-512px.jpeg', quality: Images::JPEG_QUALITY);
        $img->resize(256, 256);
        $img->save($path.$image_name.'-256px.jpeg', quality: Images::JPEG_QUALITY);
        $img->resize(128, 128);
        $img->save($path.$image_name.'-128px.jpeg', quality: Images::JPEG_QUALITY);

        // update database with photo filename as needed
        if ($rec != null) {
            // delete previous image files to keep things tidy
            if ($this->only_used_by($rec)) {
                foreach (self::PHOTO_FILE_ENDINGS as $ending) {
                    File::delete($path.$rec->photo.$ending);
                }
            }
            $rec->photo = $image_name;
            $rec->save();
        }

        // set session variable with filename (used in new user form to retrieve filename)
        session(['last_image_upload' => $image_name]);

        // send success response
        return response()->json(['success' => 'done', 'filename' => $image_name]);
    }

    /*
     * The bytes of an uploaded photo. The cropping tool sends a PNG as a data address
     * ("data:image/png;base64,..."), but anyone can post here directly, so the image is decoded
     * once to prove it is one. Anything else is a validation error on the image field.
     */
    private function image_bytes(string $upload): string
    {
        $data = preg_match('/\Adata:image\/[a-z]+;base64,(.+)\z/s', $upload, $parts) === 1 ? base64_decode($parts[1], true) : false;

        try {
            if ($data !== false && $data !== '') {
                Images::readBinary($data);

                return $data;
            }
        } catch (ImageException) {
            // not an image; refused below
        }

        throw ValidationException::withMessages(['image' => 'The photo must be an image.']);
    }

    /*
     * Whether it is safe to delete this record's current photo files when a new photo replaces it.
     * True only when the saved name is a plain file name (letters, digits, - and _, so it can't
     * point outside the photo folder) and no other record of the same kind uses the same photo.
     * Older records have some shared or unusual names, and those files are left alone.
     */
    private function only_used_by(User|Team|Gatekeeper $rec): bool
    {
        return preg_match(self::PHOTO_NAME_PATTERN, (string) $rec->photo) === 1
            && $rec->newQuery()->where('photo', $rec->photo)->whereKeyNot($rec->getKey())->doesntExist();
    }
}
