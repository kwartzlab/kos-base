<?php

namespace App\Console\Commands;

use App\Models\Gatekeeper;
use App\Models\Team;
use App\Models\User;
use App\Support\Images;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('generate:thumbnails {--type= : Image types to process (valid: all, users, teams, gatekeepers)}')]
#[Description('Regenerates image thumbnails of database-linked photos')]
class RegenerateThumbnails extends Command
{
    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $image_type = $this->option('type');

        switch ($image_type) {
            case 'users':
                $image_types = ['users'];
                break;
            case 'teams':
                $image_types = ['teams'];
                break;
            case 'gatekeepers':
                $image_types = ['gatekeepers'];
                break;
            case 'all':
                $image_types = ['users', 'teams', 'gatekeepers'];
                break;
            default:
                $this->error('No valid image type specified. Valid: all, users, teams, gatekeepers');

                return self::FAILURE;
        }

        $this->info('Regenerating image thumbnails');
        $missing = 0;

        foreach ($image_types as $image_type) {

            // grab the records we want to process
            switch ($image_type) {
                case 'users':
                    $recs = User::where('photo', '!=', null)->get();
                    break;
                case 'teams':
                    $recs = Team::where('photo', '!=', null)->get();
                    break;
                case 'gatekeepers':
                    $recs = Gatekeeper::where('photo', '!=', null)->get();
                    break;
            }
            $this->comment('Processing images for '.$image_type);

            if (count($recs) > 0) {
                $image_path = public_path().'/storage/images/'.$image_type.'/';
                foreach ($recs as $rec) {

                    // older images have file extension in db photo field so strip it off and update the record
                    if (strpos($rec->photo, '.') > 0) {
                        $rec->photo = substr($rec->photo, 0, strrpos($rec->photo, '.'));
                        $rec->save();
                    }

                    $image_file = null;
                    // look for original file in the order of preference
                    if (file_exists($image_path.$rec->photo.'.png')) {
                        $image_file = $rec->photo.'.png';
                        $image_ext = 'png';
                    } elseif (file_exists($image_path.$rec->photo.'.jpeg')) {
                        $image_file = $rec->photo.'.jpeg';
                        $image_ext = 'jpeg';
                    }

                    if ($image_file != null) {
                        $this->info('Processing '.$image_file);
                        // generate thumbnails
                        // reading turns the photo the right way up
                        $img = Images::read($image_path.$image_file);
                        // if we started with a PNG file, create a JPEG version
                        if ($image_ext == 'png') {
                            $img->save($image_path.$rec->photo.'.jpeg', quality: Images::JPEG_QUALITY);
                        }

                        // if image is not 1:1 aspect ratio, fill it out before resizing
                        if ($img->width() != $img->height()) {
                            if ($img->width() > $img->height()) {
                                $img->resizeCanvas($img->width(), $img->width(), 'ffffff');
                            } else {
                                $img->resizeCanvas($img->height(), $img->height(), 'ffffff');
                            }
                        }

                        $img->resize(512, 512);
                        $img->save($image_path.$rec->photo.'-512px.jpeg', quality: Images::JPEG_QUALITY);

                        $img->resize(256, 256);
                        $img->save($image_path.$rec->photo.'-256px.jpeg', quality: Images::JPEG_QUALITY);

                        $img->resize(128, 128);
                        $img->save($image_path.$rec->photo.'-128px.jpeg', quality: Images::JPEG_QUALITY);
                    } else {
                        $this->error('Could not find image - '.$rec->photo);
                        $missing++;
                    }
                }
            } else {
                $this->info('No images for this type to process.');
            }
        }

        $this->info('Thumbnail generation complete.');

        // The other images were done, but a missing one needs looking at.
        return $missing === 0 ? self::SUCCESS : self::FAILURE;
    }
}
