<?php

namespace Auxilium\Utilities;

use Auxilium\FormHandling\FormParameters;
use Exception;
use InvalidArgumentException;
use RuntimeException;
use SodiumException;

final class CacheUtilities
{
    public const int FORM_LIFETIME_HOURS = 48;

    private const string FILE_MAGIC = "AUX3FORMV1";

    private static ?string $encryptionKey = null;



    public static function GetFormDataDirectory(): string
    {
        return ConfigurationUtilities::GetUserConfiguration()['FileSystem']['RootStorageDirectories']['FormData'];
    }


    public static function SetFormData(string $formInstanceID, string $key, mixed $value): void
    {
        if(is_array($value))
        {
            throw new InvalidArgumentException(
                "SetFormData received an array value for key '$key' on form '$formInstanceID'."
            );
        }

        $formData = self::GetFormData($formInstanceID);
        $formData['Data'][$key] = $value;

        self::writeFormFile($formInstanceID, $formData);
    }

    public static function GetFormData(string $formInstanceID): array
    {
        if(!UUIDUtilities::IsValid($formInstanceID))
        {
            throw new Exception("Invalid form ID format");
        }

        $formData = self::readFormFile($formInstanceID);

        if($formData === null)
        {
            throw new Exception("Form does not exist: $formInstanceID");
        }

        return $formData;
    }

    public static function DoesFormExistYet(string $formInstanceID): bool
    {
        if(!UUIDUtilities::IsValid($formInstanceID))
        {
            return false;
        }

        return self::readFormFile($formInstanceID) !== null;
    }

    public static function UpdateFormData(string $formInstanceID, array $data): void
    {
        $formData = self::GetFormData($formInstanceID);

        foreach($data as $key => $value)
        {
            // Skip system fields
            if(in_array($key, ['FormInstanceID', 'submit', 'action', 'jumpToPage', 'ReCAPTCHAToken']))
            {
                continue;
            }
            $formData['Data'][$key] = $value;
        }

        self::writeFormFile($formInstanceID, $formData);
    }

    public static function CleanupOldForms(int $maxAgeHours = self::FORM_LIFETIME_HOURS): void
    {
        $formDataDir = self::GetFormDataDirectory();
        if(!is_dir($formDataDir))
        {
            return;
        }

        $files = glob($formDataDir . "/*.json") ?: [];
        $cutoffTime = time() - ($maxAgeHours * 3600);

        foreach($files as $file)
        {
            $modifiedAt = @filemtime($file);
            if($modifiedAt !== false && $modifiedAt < $cutoffTime)
            {
                @unlink($file);
            }
        }
    }

    // Updated to accept both int and string (for 'review' page)

    public static function SetCurrentPage(string $formInstanceID, int $pageNumber): void
    {
        // Deprecated - use SetCurrentPageIndex instead
        self::SetCurrentPageIndex($formInstanceID, $pageNumber);
    }

    public static function SetCurrentPageIndex(string $formInstanceID, int|string $pageIndex): void
    {
        $formData = self::GetFormData($formInstanceID);
        $formData['CurrentPageIndex'] = $pageIndex;

        self::writeFormFile($formInstanceID, $formData);
    }

    public static function MarkFormAsComplete(string $formInstanceID): void
    {
        if(!UUIDUtilities::IsValid($formInstanceID))
        {
            return;
        }

        @unlink(self::formFilePath($formInstanceID));
    }

    public static function RecordCompletedRequest(
        string  $formInstanceID,
        int     $requestIndex,
        ?string $requestID,
        mixed   $response
    ): void
    {
        $formData = self::GetFormData($formInstanceID);
        $formData['CompletedRequests'][$requestIndex] = [
            'ID'       => $requestID ?? "#$requestIndex",
            'Response' => $response,
        ];

        self::writeFormFile($formInstanceID, $formData);
    }

    public static function CreateNewForm(string $formSpecName, bool $requireAuth, array $parameters = []): string
    {
        $userID = "*";
        if($requireAuth)
        {
            SecurityUtilities::RequireLogin();
            $userID = JWTUtilities::GetJwtInfo()->Sub;
        }

        $parameters = FormParameters::validate(
            formSpec  : ConfigurationUtilities::GetFormDefinition(target: $formSpecName),
            parameters: $parameters,
        );

        $formDataTemplate = [
            "FormSpecID" => $formSpecName,
            "UserID" => $userID,
            "Parameters" => $parameters,
            "Data" => [],
            "CompletedRequests" => [],
            "CurrentPageIndex" => 0,  // track actual page index
            "Status" => "in_progress",
            "CreatedAt" => date('Y-m-d H:i:s'),
        ];

        $formInstanceID = UUIDUtilities::CreateV4();

        self::ensureFormDataDirectory();
        self::CleanupOldForms();
        self::writeFormFile($formInstanceID, $formDataTemplate);

        return $formInstanceID;
    }





    // ==================================================
    // STORAGE

    private static function formFilePath(string $formInstanceID): string
    {
        return self::GetFormDataDirectory() . "/$formInstanceID.json";
    }

    private static function ensureFormDataDirectory(): void
    {
        $formDataDir = self::GetFormDataDirectory();
        if(!is_dir($formDataDir))
        {
            if(!mkdir($formDataDir, 0700, true) && !is_dir($formDataDir))
            {
                throw new RuntimeException(sprintf('Directory "%s" was not created', $formDataDir));
            }
        }
    }

    private static function readFormFile(string $formInstanceID): ?array
    {
        $filePath = self::formFilePath($formInstanceID);

        if(!is_file($filePath))
        {
            return null;
        }

        $modifiedAt = @filemtime($filePath);
        if($modifiedAt !== false && $modifiedAt < time() - (self::FORM_LIFETIME_HOURS * 3600))
        {
            @unlink($filePath);
            return null;
        }

        $contents = @file_get_contents($filePath);
        if($contents === false)
        {
            throw new Exception("Could not read form data file");
        }

        $nonceLength = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        $magicLength = strlen(self::FILE_MAGIC);

        if(!str_starts_with($contents, self::FILE_MAGIC) || strlen($contents) <= $magicLength + $nonceLength)
        {
            error_log("[CacheUtilities] deleting unreadable form file $formInstanceID");
            @unlink($filePath);
            return null;
        }

        $nonce = substr($contents, $magicLength, $nonceLength);
        $ciphertext = substr($contents, $magicLength + $nonceLength);

        try
        {
            $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, self::getEncryptionKey());
        }
        catch(SodiumException)
        {
            $plaintext = false;
        }

        if($plaintext === false)
        {
            error_log("[CacheUtilities] deleting form file $formInstanceID that failed to decrypt");
            @unlink($filePath);
            return null;
        }

        $formData = json_decode($plaintext, true, 512, JSON_THROW_ON_ERROR);
        sodium_memzero($plaintext);

        return is_array($formData) ? $formData : null;
    }

    private static function writeFormFile(string $formInstanceID, array $formData): void
    {
        if(!UUIDUtilities::IsValid($formInstanceID))
        {
            throw new InvalidArgumentException("Invalid form ID format");
        }

        self::ensureFormDataDirectory();

        $plaintext = json_encode($formData, JSON_THROW_ON_ERROR);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, self::getEncryptionKey());
        sodium_memzero($plaintext);

        $filePath = self::formFilePath($formInstanceID);

        $previousUmask = umask(0077);
        try
        {
            $written = file_put_contents($filePath, self::FILE_MAGIC . $nonce . $ciphertext, LOCK_EX);
        }
        finally
        {
            umask($previousUmask);
        }

        if($written === false)
        {
            throw new RuntimeException("Could not write form data file");
        }

        @chmod($filePath, 0600);
    }

    private static function getEncryptionKey(): string
    {
        if(self::$encryptionKey !== null)
        {
            return self::$encryptionKey;
        }

        $secret = ConfigurationUtilities::GetUserConfiguration()['JWT']['SecretKey'] ?? '';
        if(!is_string($secret) || strlen($secret) < 32)
        {
            throw new RuntimeException('JWT.SecretKey must be set (at least 32 characters) to store form data');
        }

        // a separate key for form storage, so the JWT signing key is never used for encryption directly
        self::$encryptionKey = hash_hkdf('sha256', $secret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'auxilium-portal-formdata-v1');

        return self::$encryptionKey;
    }
}
