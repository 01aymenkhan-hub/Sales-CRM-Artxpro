<?php

namespace App\Http\Controllers;

use App\Models\DealClosureRequest;
use App\Models\Document;
use App\Models\Lead;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function store(Request $request, Lead $lead): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403);
        }

        $validated = $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,webp,zip', 'max:20480'],
            'category' => ['required', 'in:proposal,quotation,invoice,payment_receipt,contract,pricing,demo_notes,project_report,general'],
            'deal_closure_request_id' => ['nullable', 'integer', 'exists:deal_closure_requests,id'],
        ]);

        $dealId = null;
        if (!empty($validated['deal_closure_request_id'])) {
            $deal = DealClosureRequest::findOrFail($validated['deal_closure_request_id']);
            if ((int) $deal->lead_id !== (int) $lead->id) {
                abort(403, 'Selected deal package does not belong to this lead.');
            }
            $ownerId = $deal->sales_person_id ?: $deal->closer_id;
            if (!$user->isAdmin() && (int) $ownerId !== (int) $user->id) {
                abort(403, 'Unauthorized to attach files to another Sales Person\'s deal.');
            }
            $dealId = $deal->id;
        }

        $file = $request->file('document');
        $storedPath = $file->store('crm_documents/' . $lead->id);
        $rawBytes = Storage::get($storedPath);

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
            'file_contents' => $rawBytes !== null ? base64_encode($rawBytes) : null,
        ]);

        AuditService::log('document_uploaded', $doc, null, [
            'original_name' => $doc->original_name,
            'category' => $doc->category,
            'lead' => $lead->business_name,
        ], $user);

        return back()->with('success', 'Document uploaded securely.');
    }

    public function download(Document $document): StreamedResponse
    {
        $user = Auth::user();
        $document->loadMissing(['lead', 'dealClosureRequest', 'clientProject']);

        if (!$user->isAdmin()) {
            $isUploader = (int) $document->uploaded_by === (int) $user->id;
            if ($document->client_project_id) {
                $projectOwnerId = $document->clientProject?->owner_sales_person_id;
                if (!$isUploader && (int) $projectOwnerId !== (int) $user->id) {
                    abort(403, 'Unauthorized: Project files are restricted to Sales Head and the owning Sales Person.');
                }
            } elseif ($document->deal_closure_request_id) {
                $ownerId = $document->dealClosureRequest?->sales_person_id ?: $document->dealClosureRequest?->closer_id;
                if (!$isUploader && (int) $ownerId !== (int) $user->id) {
                    abort(403, 'Unauthorized: Deal documents are restricted to Sales Head and the owning Sales Person.');
                }
            } elseif ($document->lead && !$user->canAccessLead($document->lead) && !$isUploader) {
                abort(403, 'Unauthorized: You do not have permission to download this document.');
            }
        }

        if (!$document->ensureAvailableOnStorage()) {
            abort(404, 'File not found on storage.');
        }

        AuditService::log('document_downloaded', $document, null, [
            'file' => $document->original_name,
        ], $user);

        $safeName = preg_replace('/[^\w.\- ()]/', '_', basename((string) ($document->original_name ?: $document->file_name))) ?: 'document';

        return Storage::download($document->file_path, $safeName);
    }

    /**
     * Safe inline preview for images & PDFs in the Files & Reports tab.
     */
    public function preview(Document $document)
    {
        $user = Auth::user();
        $document->loadMissing(['lead', 'dealClosureRequest', 'clientProject']);

        if (!$user->isAdmin()) {
            $isUploader = (int) $document->uploaded_by === (int) $user->id;
            if ($document->client_project_id) {
                $projectOwnerId = $document->clientProject?->owner_sales_person_id;
                if (!$isUploader && (int) $projectOwnerId !== (int) $user->id) {
                    abort(403);
                }
            } elseif ($document->deal_closure_request_id) {
                $ownerId = $document->dealClosureRequest?->sales_person_id ?: $document->dealClosureRequest?->closer_id;
                if (!$isUploader && (int) $ownerId !== (int) $user->id) {
                    abort(403);
                }
            } elseif ($document->lead && !$user->canAccessLead($document->lead) && !$isUploader) {
                abort(403);
            }
        }

        if (!$document->ensureAvailableOnStorage()) {
            abort(404, 'File not found on storage.');
        }

        $allowedInline = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif'];
        $ext = strtolower((string) $document->file_extension);
        if (!in_array($ext, $allowedInline, true)) {
            return $this->download($document);
        }

        $safeName = preg_replace('/[^\w.\- ()]/', '_', basename((string) ($document->original_name ?: $document->file_name))) ?: 'preview';

        return response()->file(Storage::path($document->file_path), [
            'Content-Type' => $document->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Document $document): RedirectResponse
    {
        $user = Auth::user();
        $document->loadMissing(['lead', 'dealClosureRequest']);

        if (!$user->isAdmin()) {
            if ((int) $document->uploaded_by !== (int) $user->id) {
                abort(403, 'Unauthorized to delete this document.');
            }
            if ($document->lead && !$user->canAccessLead($document->lead)) {
                abort(403, 'Unauthorized: You no longer have access to this lead record.');
            }
            if ($document->dealClosureRequest && $document->dealClosureRequest->isWon()) {
                abort(403, 'Receipts and contracts attached to a closed won deal cannot be deleted.');
            }
        }

        if (Storage::exists($document->file_path)) {
            Storage::delete($document->file_path);
        }

        AuditService::log('document_deleted', $document, null, [
            'original_name' => $document->original_name,
        ], $user);

        $document->delete();

        return back()->with('success', 'Document deleted successfully.');
    }
}
