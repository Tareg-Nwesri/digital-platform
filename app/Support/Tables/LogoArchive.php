<?php

namespace App\Support\Tables;

use App\Domain\Teams\Models\Team;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Downloads the original logo files of a set of teams as one ZIP, each
 * named after its team's slug. Teams without a logo are skipped.
 */
final class LogoArchive
{
    /**
     * @param  iterable<Team>  $teams
     */
    public static function download(iterable $teams, string $basename): BinaryFileResponse
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('logos-', true).'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $added = [];

        foreach ($teams as $team) {
            $logo = $team->getFirstMedia('logo');

            if ($logo === null || isset($added[$team->getKey()])) {
                continue;
            }

            $stream = $logo->stream();
            $extension = pathinfo($logo->file_name, PATHINFO_EXTENSION) ?: 'png';
            $zip->addFromString($team->slug.'.'.strtolower($extension), (string) stream_get_contents($stream));
            fclose($stream);
            $added[$team->getKey()] = true;
        }

        if ($added === []) {
            $zip->addFromString('README.txt', __('No logos have been uploaded for these teams.'));
        }

        $zip->close();

        return response()->download($path, $basename.'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }
}
