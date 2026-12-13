<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\FaceService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class FaceController extends BaseController
{
    private function faceService(): FaceService
    {
        return new FaceService(db_connect(), service('fieldCrypto'), service('settings'), service('audit'));
    }

    public function enrollForm(): string
    {
        $user = $this->currentUser();
        $meta = $user->employeeId !== null ? $this->faceService()->activeTemplateMeta($user->employeeId) : null;

        return $this->render('face/enroll', [
            'pageTitle'      => 'Pendaftaran Wajah',
            'activeMenu'     => 'face',
            'templateMeta'   => $meta,
            'consentVersion' => (string) service('settings')->get('consent_text_version'),
        ]);
    }

    public function enrollApi(): ResponseInterface
    {
        $user = $this->currentUser();
        if ($user->employeeId === null) {
            return $this->response->setStatusCode(422)->setJSON([
                'ok'      => false,
                'message' => 'Akun Anda belum terhubung dengan data karyawan.',
            ]);
        }

        $body = $this->request->getJSON(true);
        if (! is_array($body)) {
            return $this->response->setStatusCode(400)->setJSON(['ok' => false, 'message' => 'Format permintaan harus JSON.']);
        }

        $res = $this->faceService()->enroll(
            actorUserId: $user->id,
            employeeId: $user->employeeId,
            descriptors: is_array($body['descriptors'] ?? null) ? $body['descriptors'] : [],
            consentAccepted: (bool) ($body['consent_accepted'] ?? false),
            qualityScore: isset($body['quality_score']) && is_numeric($body['quality_score']) ? (float) $body['quality_score'] : null,
        );

        if (! $res['ok']) {
            return $this->response->setStatusCode(422)->setJSON($res);
        }

        return $this->response->setStatusCode(201)->setJSON([
            'ok'      => true,
            'id'      => $res['id'],
            'message' => 'Data wajah berhasil didaftarkan dan dienkripsi.',
        ]);
    }

    public function revoke(): RedirectResponse
    {
        $user = $this->currentUser();
        if ($user->employeeId !== null) {
            $this->faceService()->revoke($user->id, $user->employeeId);
        }

        return redirect()->to('/face/enroll')->with('success', 'Data biometrik wajah Anda telah dihapus.');
    }

    public function challengeApi(): ResponseInterface
    {
        $challenge = $this->faceService()->issueLivenessChallenge($this->currentUser()->id);

        return $this->response->setJSON(['ok' => true, 'data' => $challenge]);
    }
}
