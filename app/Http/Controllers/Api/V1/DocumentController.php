<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\DealClosureRequest;
use App\Models\Document;
use App\Models\Lead;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends ApiController
{
    /**
     * Upload a document securely to a Lead (or Closer's Deal Closure Request).
     */
    public function store(Request $request, Lead $lead): JsonResponse
    {
        $user = $this->currentUser();
        if (!$user->canAccessLead($lead)) {
            return $this->fail('Unauthorized.', 403);
        }

        $validated = $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,zip', 'max:20480'],
            'category' => ['required', 'in:proposal,contract,pricing,demo_notes,general'],
            'deal_closure_request_id' => ['nullable', 'integer', 'exists:deal_closure_requests,id'],
        ]);

        $dealId = null;
        if (!empty($validated['deal_closure_request_id'])) {
            if ($user->isBooker()) {
                return $this->fail('Bookers cannot attach files directly to Deal Closure packages.', 403);
            }
            $deal = DealClosureRequest::findOrFail($validated['deal_closure_request_id']);
            if ((int) $deal->lead_id !== (int) $lead->id) {
                return $this->fail('Selected deal package does not belong to this lead.', 403);
            }
            if ($user->isCloser() && (int) $deal->closer_id !== (int) $user->id) {
                return $this->fail('Unauthorized to attach files to another Closer\'s deal.', 403);
            }
            $dealId = $deal->id;
        }

        $file = $request->file('document');
        $storedPath = $file->store('crm_documents/' . $lead->id);

        $doc = Document::create([
            'lead_id' => $lead->id,
            'deal_closure_request_id' => $dealId,
            'uploaded_by' => $user->id,
            'file_name' => basename($storedPath),
            'original_name' => $file->getClientOriginalName(),
            'file_path' => $storedPath,
            'file_size_bytes' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
            'file_extension' => strtolower($file->getClientOriginalExtension()),
            'category' => $validated['category'],
        ]);

        AuditService::log('document_uploaded', $doc, null, [
            'original_name' => $doc->original_name,
            'lead' => $lead->business_name,
        ], $user);

        return $this->created([
            'document' => [
                'id' => $doc->id,
                'lead_id' => $doc->lead_id,
                'deal_closure_request_id' => $doc->deal_closure_request_id,
                'original_name' => $doc->original_name,
                'category' => $doc->category,
                'formatted_size' => $doc->formatted_size,
                'mime_type' => $doc->mime_type,
                'file_extension' => $doc->file_extension,
                'download_url' => url("/api/v1/documents/{$doc->id}/download"),
                'created_at' => $doc->created_at?->toIso8601String(),
            ],
        ], 'Document uploaded securely.');
    }

    /**
     * Download a document with strict fail-closed record-level authorization.
     */
    public function download(Document $document): StreamedResponse|JsonResponse
    {
        $user = $this->currentUser();
        $document->loadMissing(['lead', 'dealClosureRequest']);

        if (!$user->isAdmin()) {
            if ($document->deal_closure_request_id) {
                if (!$user->isCloser() || (int) ($document->dealClosureRequest?->closer_id ?? 0) !== (int) $user->id) {
                    return $this->fail('Unauthorized: Deal contract documents are restricted to Admin and the assigned Closer.', 403);
                }
            } elseif (!$document->lead || !$user->canAccessLead($document->lead)) {
                return $this->fail('Unauthorized: You do not have permission to view or download this document.', 403);
            }
        }

        if (!Storage::exists($document->file_path)) {
            return $this->fail('File not found on storage.', 404);
        }

        AuditService::log('document_downloaded', $document, null, [
            'file' => $document->original_name,
        ], $user);

        $safeName = preg_replace('/[^\w.\- ()]/', '_', basename((string) ($document->original_name ?: $document->file_name))) ?: 'document';

        return Storage::download($document->file_path, $safeName);
    }

    /**
     * Delete a document if authorized and not attached to an Admin-approved deal.
     */
    public function destroy(Document $document): JsonResponse
    {
        $user = $this->currentUser();
        $document->loadMissing(['lead', 'dealClosureRequest']);

        if (!$user->isAdmin()) {
            if ((int) $document->uploaded_by !== (int) $user->id) {
                return $this->fail('Unauthorized to delete this document.', 403);
            }
            if (!$document->lead || !$user->canAccessLead($document->lead)) {
                return $this->fail('Unauthorized: You no longer have access to this lead record.', 403);
            }
            if ($document->dealClosureRequest && $document->dealClosureRequest->status === 'admin_approved') {
                return $this->fail('Contracts attached to an Admin-approved deal cannot be deleted.', 403);
            }
        }

        if (Storage::exists($document->file_path)) {
            Storage::delete($document->file_path);
        }

        AuditService::log('document_deleted', $document, null, [
            'original_name' => $document->original_name,
        ], $user);

        $document->delete();

        return $this->ok(null, 'Document deleted successfully.');
    }
}
