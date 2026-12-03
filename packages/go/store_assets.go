package jamsrpay

import (
	"context"
	"net/http"
)

type StoreAssetsService struct {
	http *httpTransport
}

func (s *StoreAssetsService) List(
	ctx context.Context,
	storeID string,
	opts ...RequestOption,
) ([]StoreAsset, error) {
	id, err := requirePathParam(storeID, "storeID")
	if err != nil {
		return nil, err
	}
	var out ListStoreAssetsResponse
	if err := s.http.requestJSON(ctx, http.MethodGet, "/v1/store-assets/"+id, nil, false, false, &out, opts...); err != nil {
		return nil, err
	}
	return out.StoreAssets, nil
}
