<?php

namespace App\Http\Request;

class ValidationRules
{
    public function getTokenValidationRules(): array
    {
        return ([
            'client_id' => 'required',
            'client_secret' => 'required',
        ]);
    }

    public function getLoginValidationRules(): array
    {
        return ([
            'username' => 'required',
            'password' => 'required',
            'client_id' => 'required',
            'client_secret' => 'required',
        ]);
    }


    public function getRegistrationValidationRules(): array
    {
        return ([
            'first_name' => 'required|max:100',
            'last_name' => 'required|max:100',
            'middle_name' => 'nullable|max:100',
            'email' => 'required|string|email|max:225|unique:person',
            'password' => ['required', 'regex:/^(?=.*?[a-z])(?=.*?[0-9])(?=.*?[^\w\s]).{8,}$/'],
            'password_confirmation' => 'required|same:password',
            'phone_number' => 'unique:person',
            'country_code' => 'required',
            'type' => 'nullable|string|in:bot',
            // No exists: rule, so the endpoint cannot be used to probe which emails are registered.
            'parent_user_email' => 'nullable|email|max:225',
        ]);
    }

    public function getVerifyOtpValidationRules(): array
    {
        return ([
            'otp' => 'required',
            'username' => 'required',
            'client_id' => 'required',
            'client_secret' => 'required',
        ]);
    }

    public function getSocialLoginValidationRules(): array
    {
        return ([
            'provider' => 'required'
        ]);
    }

    public function getSocialCallbackValidationRules(): array
    {
        return ([
            'client_id' => 'required',
            'client_secret' => 'required',
            'provider' => 'required',
            'code' => 'required'
        ]);
    }

    public function getChangePasswordValidationRules(): array
    {
        return ([
            'current_password' => 'required',
            'new_password' => ['required', 'regex:/^(?=.*?[a-z])(?=.*?[0-9])(?=.*?[^\w\s]).{8,}$/', 'different:current_password'],
            'confirm_password' => 'required|same:new_password'
        ]);
    }

    public function getUpdateProfileValidatonRules(): array
    {
        return ([
            'first_name' => 'required|max:100',
            'last_name' => 'required|max:100',
            'middle_name' => 'nullable|max:100',
            'city' => 'nullable',
            'state' => 'nullable',
            'country' => 'nullable',
            'postal_code' => 'nullable',
            'phone_number' => 'nullable|digits:10',
        ]);
    }

    public function getUpdateProfilePictureValidatonRules(): array
    {
        return ([
            'profile_picture' => 'required|file|mimetypes:image/jpeg,image/jpg,image/png|max:5120',
            'is_update' => 'boolean'
        ]);
    }

    public function getForgotPasswordSendOtpValidationRules(): array
    {
        return ([
            'email' => 'required|string|email|max:225|regex:/^\S*$/u',
        ]);
    }

    public function getForgotPasswordVerifyOtpValidationRules(): array
    {
        return ([
            'otp' => 'required',
            'username' => 'required',
        ]);
    }

    public function getForgotPasswordUpdateValidationRules(): array
    {
        return ([
            'username' => 'required',
            'new_password' => ['required', 'regex:/^(?=.*?[a-z])(?=.*?[0-9])(?=.*?[^\w\s]).{8,}$/', 'different:current_password'],
            'confirm_password' => 'required|same:new_password'
        ]);
    }
    public function getVerifyPhoneValidatonRules(): array
    {
        return ([
            'phone_number' => 'required|digits:10',
            'mobile_carrier' => 'required'
        ]);
    }

    public function getVerifyOtpValidatonRules(): array
    {
        return ([
            'otp' => 'required|digits:6',
        ]);
    }

    public function getUserReSendOtpValidationRules(): array
    {
        return ([
            'email' => 'required|string|email|max:225',
        ]);
    }

    public function getStatementValidationRules(): array
    {
        return [
            'topic_num' => 'required',
            'camp_num' => 'required',
            'as_of' => 'in:default,review,bydate',
            'as_of_date' => 'required_if:as_of,bydate'
        ];
    }

    public function getEditCaseValidationRules(): array
    {
        return ([
            'record_id' => 'required',
            'event_type' => 'required'
        ]);
    }

    public function getNewsFeedValidationRules(): array
    {
        return [
            'topic_num' => 'required',
            'camp_num' => 'required',
        ];
    }

    public function getAdsValidationRules(): array
    {
        return [
            'page_name' => 'required|string'
        ];
    }

    public function getImageValidationRules(): array
    {
        return [
            'page_name' => 'required|string'
        ];
    }

    public function getNewsFeedDeleteValidationRules(): array
    {
        return [
            'newsfeed_id' => 'required|exists:news_feed,id',
        ];
    }

    public function getNewsFeedEditValidationRules(): array
    {
        return [
            'newsfeed_id' => 'required|exists:news_feed,id',
        ];
    }

    public function getNewsFeedUpdateValidationRules(): array
    {
        return [
            'display_text' => 'required|max:256',
            'link' => ['required', 'regex:/(https?:\/\/(?:www\.|(?!www))[a-zA-Z0-9][a-zA-Z0-9-]+[a-zA-Z0-9]\.[^\s]{2,}|^(www)\.[a-zA-Z0-9][a-zA-Z0-9-]+[a-zA-Z0-9]\.[^\s]{2,}|https?:\/\/^(?:www\.|(?!www))[a-zA-Z0-9]\.[^\s]{2,}|www\.[a-zA-Z0-9]\.[^\s]{2,}|https?:\/\/[a-zA-Z0-9][^\s]{2,}|^[a-zA-Z0-9]+\.[^\s]{2,})/'],
            'available_for_child' => 'required|boolean',
            'newsfeed_id' => 'required|exists:news_feed,id',
            'submitter_nick_id' => 'required'
        ];
    }

    public function getCampStoreValidationRules(): array
    {
        $regex = '/(http(s?):\/\/)([a-z0-9\-]+\.)+[a-z]{2,4}(\.[a-z]{2,4})*(\/[^ ]+)*/i';

        return ([
            'nick_name' => 'required',
            'camp_name' => 'required|max:80',
            'camp_about_url' => 'nullable|max:1024|regex:' . $regex,
            'parent_camp_num' => 'nullable',
            'asof' => 'in:default,review,bydate'
        ]);
    }

    public function getTopicStoreValidationRules(): array
    {
        return ([
            'topic_name' => 'required|max:100',
            'namespace' => 'required',
            'create_namespace' => 'required_if:namespace,other|max:100',
            'nick_name' => 'required',
            'asof' => 'in:default,review,bydate',
            'tags' => 'array',
            'is_rank_hidden' => 'boolean'
        ]);
    }

    public function getCampRecordValidationRules(): array
    {
        return ([
            'topic_num' => 'required|numeric',
            'camp_num' => 'required|numeric',
            'as_of' => 'in:default,review,bydate',
            'as_of_date' => 'required_if:as_of,bydate'
        ]);
    }

    public function getTopicRecordValidationRules(): array
    {
        return ([
            'topic_num' => 'required',
            'camp_num' => 'required',
            'as_of' => 'in:default,review,bydate',
            'as_of_date' => 'required_if:as_of,bydate'
        ]);
    }

    public function getAllParentCampValidationRules(): array
    {
        return ([
            'topic_num' => 'required'
        ]);
    }

    public function getDeactivateUserValidationRules(): array
    {
        return ([
            'user_id' => 'required'
        ]);
    }

    public function getUploadFileValidationRules(): array
    {
        return ([
            'file' => 'required',
            'file.*' => 'max:5120',
            //'file.*' => 'mimes:jpeg,bmp,png,jpg,gif',
            'name.*' => 'required|unique:uploads,file_name,NULL,id,deleted_at,NULL'
        ]);
    }

    public function getNewsFeedStoreValidationRules(): array
    {
        return [
            'topic_num' => 'required',
            'camp_num' => 'required',
            'available_for_child' => 'required|boolean',
            "link" => ['required', 'regex:/(https?:\/\/(?:www\.|(?!www))[a-zA-Z0-9][a-zA-Z0-9-]+[a-zA-Z0-9]\.[^\s]{2,}|^(www)\.[a-zA-Z0-9][a-zA-Z0-9-]+[a-zA-Z0-9]\.[^\s]{2,}|https?:\/\/^(?:www\.|(?!www))[a-zA-Z0-9]\.[^\s]{2,}|www\.[a-zA-Z0-9]\.[^\s]{2,}|https?:\/\/[a-zA-Z0-9][^\s]{2,}|^[a-zA-Z0-9]+\.[^\s]{2,})/'],
            "display_text" => 'required|max:256',
            "submitter_nick_id" => 'required'
        ];
    }

    public function getThreadStoreValidationRules(): array
    {
        return ([
            'title'    => 'required|max:100',
            'nick_name' => 'required',
            'camp_num' => 'required',
            'topic_num' => 'required',
            'topic_name' => 'required',
        ]);
    }

    public function getThreadListValidationRules(): array
    {
        return ([
            'camp_num' => 'required',
            'topic_num' => 'required',
            'type' => 'required',
        ]);
    }

    public function getThreadUpdateValidationRules(): array
    {
        return ([
            'title'    => 'required|max:100',
            'camp_num' => 'required',
            'topic_num' => 'required',
        ]);
    }

    public function getPostStoreValidationRules(): array
    {
        return ([
            'body' => 'required',
            'nick_name' => 'required',
            'camp_num' => 'required',
            'topic_num' => 'required',
            'topic_name' => 'required',
            'thread_id' => 'required',
        ]);
    }

    public function getPostUpdateValidationRules(): array
    {
        return ([
            'body' => 'required',
            'camp_num' => 'required',
            'topic_num' => 'required',
            'topic_name' => 'required',
            'thread_id' => 'required',
        ]);
    }

    public function getStatementHistoryValidationRules(): array
    {
        return [
            'topic_num' => 'required|numeric',
            'camp_num' => 'required|numeric',
            'type' => 'in:objected,in_review,old,live,all',
            'as_of' => 'in:default,review,bydate',
            'as_of_date' => 'required_if:as_of,bydate',
            'per_page' => 'required',
            'page' => 'required',
        ];
    }

    public function getAddDirectSupportRule(): array
    {
        return [
            'topic_num' => 'required|integer',
            'nick_name_id' => 'required',
            //'camps' => 'required|array|min:1',
            //'camps.*.camp_num' => 'required|integer',
            //'camps.*.support_order' => 'required|integer'
        ];
    }

    public function getAddDelegateSupportRule(): array
    {
        return [
            'topic_num' => 'required|integer',
            'nick_name_id' => 'required|integer',
            'delegated_nick_name_id' => 'required|integer'
        ];
    }

    public function getAllCampSubscriptionValidationRules(): array
    {
        return [
            'topic_num' => 'required',
            'camp_num' => 'required',
            'checked' => 'required|boolean',
            'subscription_id' => 'required_if:checked,false'
        ];
    }

    public function getActivityLogValidationRules(): array
    {
        return [
            'per_page' => 'required',
            'page' => 'required',
            'log_type' => 'required|in:topic/camps,threads'
        ];
    }

    public function getStatementStoreValidationRules(): array
    {
        return [
            'topic_num' => 'required',
            'camp_num' => 'required',
            'statement' => 'required',
            'nick_name' => 'required',
            'submitter' => 'required',
            'event_type' => 'required|in:create,update,edit,objection',
            'statement_id' => 'required_if:event_type,objection|required_if:event_type,edit',
            'objection_reason' => 'required_if:event_type,objection'
        ];
    }
    public function getPostStatementCountValidationRules(): array
    {
        return [
            'topic_num' => 'required|integer|max:' . PHP_INT_MAX,
            'camp_num' => 'required|integer|max:' . PHP_INT_MAX,
            'statement_id' => 'required|integer|max:' . PHP_INT_MAX,
        ];
    }

    public function getPostVerifyEmailValidationRules(): array
    {
        return ([
            'client_id' => 'required',
            'client_secret' => 'required',
            'provider' => 'required',
            'code' => 'required',
            'otp' => 'required',
            'email' =>  'required|string|email|max:225|regex:/^\S*$/u',
        ]);
    }

    public function getReSendOtpVerifyEmailValidationRules(): array
    {
        return ([
            'client_id' => 'required',
            'client_secret' => 'required',
            'provider' => 'required',
            'code' => 'required',
            'email' =>  'required|string|email|max:225|regex:/^\S*$/u',
        ]);
    }

    public function getCampBreadCrumbValidationRules(): array
    {
        return ([
            'topic_num' => 'required',
            'camp_num' => 'required',
            'as_of' => 'in:default,review,bydate',
            'as_of_date' => 'required_if:as_of,bydate'
        ]);
    }

    public function getCommitChangeValidationRules(): array
    {
        return ([
            'id' => 'required',
            'type' => 'in:statement,camp,topic',
        ]);
    }

    public function getDiscardChangeValidationRules(): array
    {
        return ([
            'id' => 'required',
            'type' => 'required|in:statement,camp,topic',
        ]);
    }

    public function getStatementComparisonValidationRules(): array
    {
        return ([
            'ids' => 'required',
            'topic_num' => 'required',
            'camp_num' => 'required',
        ]);
    }

    public function getCampActivityLogValidationRules(): array
    {
        return [
            'topic_num' => 'required|integer',
            'camp_num' => 'required|integer'
        ];
    }

    public function getAgreeToChangeValidationRules(): array
    {
        return ([
            'record_id' => 'required',
            'user_agreed' => 'required|boolean',
            'topic_num' => 'required',
            'camp_num' => 'required',
            'change_for' => 'required|in:topic,camp,statement',
            'nick_name_id' => 'required',
        ]);
    }

    public function getAgreeToChangeForLiveJobValidationRules(): array
    {
        return ([
            'record_id' => 'required',
            'topic_num' => 'required',
            'camp_num' => 'required',
            'change_for' => 'required|in:topic,camp,statement',
        ]);
    }

    public function getTopicHistoryValidationRules(): array
    {
        return ([
            'topic_num' => 'required|numeric',
            'per_page' => 'required',
            'page' => 'required',
            'type' => 'in:objected,live,in_review,old,all',
        ]);
    }

    public function getCampHistoryValidationRules(): array
    {
        return ([
            'topic_num' => 'required|numeric',
            'camp_num' => 'required|numeric',
            'type' => 'in:objected,live,in_review,old,all',
            'per_page' => 'required',
            'page' => 'required',
        ]);
    }

    public function getManageCampValidationRules(): array
    {
        return [
            'topic_num' => 'required',
            'camp_num' => 'required',
            'camp_id' => 'required',
            'nick_name' => 'required',
            'submitter' => 'required',
            'camp_name' => 'required|max:80',
            'camp_about_url' => ['regex:/(https?:\/\/(?:www\.|(?!www))[a-zA-Z0-9][a-zA-Z0-9-]+[a-zA-Z0-9]\.[^\s]{2,}|^(www)\.[a-zA-Z0-9][a-zA-Z0-9-]+[a-zA-Z0-9]\.[^\s]{2,}|https?:\/\/^(?:www\.|(?!www))[a-zA-Z0-9]\.[^\s]{2,}|www\.[a-zA-Z0-9]\.[^\s]{2,}|https?:\/\/[a-zA-Z0-9][^\s]{2,}|^[a-zA-Z0-9]+\.[^\s]{2,})/', 'nullable'],
            'event_type' => 'required|in:update,edit,objection',
            'objection_reason' => 'required_if:event_type,objection'
        ];
    }

    public function checkCampStatusValidationRules(): array
    {
        return [
            'topic_num' => 'required|integer|max:' . PHP_INT_MAX,
            'camp_num' => 'required|integer|max:' . PHP_INT_MAX,
        ];
    }

    public function getManageTopicValidationRules(): array
    {
        return [
            'topic_num' => 'required',
            'topic_id' => 'required',
            'submitter' => 'required',
            'topic_name' => 'required',
            'nick_name' => 'required',
            'namespace_id' => 'required_unless:event_type,objection',
            'event_type' => 'required|in:update,edit,objection',
            'objection_reason' => 'required_if:event_type,objection',
            'is_rank_hidden' => 'boolean'
        ];
    }

    public function getUpdateFcmTokenValidationRules(): array
    {
        return ([
            'fcm_token' => 'required',
        ]);
    }

    public function getParseStatementValidationRules(): array
    {
        return ([
            'value' => 'present|string'
        ]);
    }

    public function getMetaTagsValidationRules(): array
    {
        return [
            'page_name' => 'required|string|alpha',
        ];
    }

    public function getMetaTagsByTopicCampValidationRules(): array
    {
        return [
            'keys.topic_num' => 'required|numeric|gt:0',
            'keys.camp_num' => 'required|numeric|gt:0',
        ];
    }

    public function getMetaTagsVideoValidationRules(): array
    {
        return [
            'keys.video_id' => 'required|numeric|gt:0',
        ];
    }

    public function getMetaTagsKeywordsValidationRules(): array
    {
        return [
            'keys.keywords' => 'required',
        ];
    }

    public function notifyIfTopicNotExistValidationRules(): array
    {
        return [
            'topic_num' => 'required_if:is_type,topic|required_if:is_type,statement|numeric|gt:0',
            'camp_num' => 'required_if:is_type,topic|required_if:is_type,statement|numeric|gt:0',
            'nick_id' => 'required_if:is_type,nickname|numeric|gt:0',
            'thread_id' => 'required_if:is_type,thread|numeric|gt:0',
            'url' => 'required',
        ];
    }

    public function getLoginAsUserValidationRules(): array
    {
        return ([
            'id' => 'required',
        ]);
    }

    public function getEmbeddedCodeTrackingRules(): array
    {
        return ([
            'url' => 'required|unique:embedded_code_tracking|url',
            'ip_address' => 'sometimes|nullable|ip',
            'user_agent' => 'sometimes|nullable|string',
        ]);
    }

    public function getChangeSupportersValidationRules(): array
    {
        return [
            'topic_num' => 'required|numeric|gt:0',
            'camp_num' => 'required|numeric|gt:0',
            'change_id' => 'required|numeric|gt:0',
            'type' => 'required|in:topic,camp,statement',
        ];
    }

    public function getUserSupportsValidationRules(): array
    {
        return ([
            'namespace' => 'integer'
        ]);
    }

    public function getThreadByIdValidationRules(): array
    {
        return ([
            'camp_num' => 'required|numeric|gt:0',
            'topic_num' => 'required|numeric|gt:0',
            'thread_id' => 'exists:thread,id'
        ]);
    }

    public function getTagsListingValidationRules(): array
    {
        return [
            'page' => 'required_with:per_page|numeric|gt:0',
            'per_page' => 'required_with:page|numeric|gt:0',
            'sort_by' => 'in:asc,desc'
        ];
    }

    public function createUserTagsValidationRules(): array
    {
        return  [
            'user_tags' => 'required|array',  // Ensure user_tags is required and an array
            'user_tags.*' => 'integer|exists:tags,id',       // Ensure each element in user_tags is an integer
        ];
    }

    public function updateReadAllValidationRules(): array
    {
        return [
            'is_read' => 'required|string|in:all,selected',
            'ids' => 'required_if:is_read,selected|array',
        ];
    }

    public function updateDeleteAllValidationRules(): array
    {
        return [
            'is_delete' => 'required|string|in:all,selected',
            'ids' => 'required_if:is_delete,selected|array',
        ];
    }

    public function getSiblingCampsValidationRules(): array
    {
        return ([
            'topic_num' => 'required|numeric',
            'camp_num' => 'required|numeric',
            'parent_camp_num' => 'required|numeric',
        ]);
    }

    public function getSignPetitionRules(): array
    {
        return [
            'camp_num' => 'required|numeric|gt:0|max:' . PHP_INT_MAX,
            'topic_num' => 'required|numeric|gt:0|max:' . PHP_INT_MAX,
            'nick_name_id' => 'required|numeric|gt:0|max:' . PHP_INT_MAX,
        ];
    }

    public function getUpdateEmailRules(): array
    {
        return ([
            'email' => 'required|string|email|max:225|unique:person',
        ]);
    }

    public function getVerfiyAndUpdateEmailRules(): array
    {
        return ([
            'email' => 'required|string|email|max:225|unique:person',
            'otp' => 'required|digits:6',
        ]);
    }

    public function getAddEmailRules(): array
    {
        return ([
            'email' => 'required|string|email|max:225|unique:user_email'
        ]);
    }

    public function getfacebookDeleteDataCallBackValidationRules(): array
    {
        return ([
            'signed_request' => 'required'
        ]);
    }

    public function getfacebookDeleteDataStatusValidationRules(): array
    {
        return ([
            'confirmation_code' => 'required'
        ]);
    }

    public function getGravatarValidatonRules(): array
    {
        return ([
            'email' => 'required'
        ]);
    }

    public function getRemoveSupportValidationRules(): array
    {
        return [
            'topic_num' => 'required|integer',
            'nick_name_id' => 'required|integer',
            'action' => 'required|in:all,partial',
        ];
    }

    public function getUpdateSupportOrderValidationRules(): array
    {
        return [
            'topic_num' => 'required|integer',
            'nick_name_id' => 'required|integer',
            'order_update' => 'required|array',
        ];
    }

    public function getRemoveDelegateSupportValidationRules(): array
    {
        return [
            'topic_num' => 'required|integer',
            'nick_name_id' => 'required|integer',
            'delegated_nick_name_id' => 'required|integer'
        ];
    }

    public function getPasskeyRegisterRules(): array
    {
        return [
            'credential' => 'required|array',
            'credential.id' => 'required|string',
            'credential.response' => 'required|array',
            'credential.response.clientDataJSON' => 'required|string',
            'credential.response.attestationObject' => 'required|string',
            'credential.response.transports' => 'nullable|array|max:6',
            'credential.response.transports.*' => 'string|in:usb,nfc,ble,internal,hybrid,smart-card',
            'label' => 'nullable|string|max:100',
        ];
    }

    public function getPasskeyLoginVerifyRules(): array
    {
        return [
            'challenge_id' => 'required|string',
            'credential' => 'required|array',
            'credential.id' => 'required|string',
            'credential.response' => 'required|array',
            'credential.response.clientDataJSON' => 'required|string',
            'credential.response.authenticatorData' => 'required|string',
            'credential.response.signature' => 'required|string',
            'credential.response.userHandle' => 'nullable|string',
        ];
    }
}
